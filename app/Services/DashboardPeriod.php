<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DashboardPeriod
{
    public const LABELS = ['day' => 'День', 'week' => 'Неделя', 'month' => 'Месяц'];

    public readonly CarbonImmutable $start;

    public readonly CarbonImmutable $end;

    private readonly int $steps;

    private readonly int $stepSeconds;

    public function __construct(public readonly string $name)
    {
        [$this->steps, $this->stepSeconds] = match ($name) {
            'day' => [24, 3600],
            'week' => [7, 86400],
            'month' => [30, 86400],
        };
        $this->end = CarbonImmutable::now('UTC')->startOfSecond();
        $this->start = $this->end->subSeconds($this->steps * $this->stepSeconds);
    }

    public function labels(): array
    {
        $labels = [];
        for ($i = 1; $i <= $this->steps; $i++) {
            $time = $this->start->addSeconds($i * $this->stepSeconds);
            $labels[] = $time
                ->timezone(config('parking.timezone'))
                ->format($this->name === 'day' ? 'H:i' : 'd.m');
        }

        return $labels;
    }

    public function counts(Builder $query, string $field = 'created_at'): array
    {
        $totals = $query
            ->where($field, '>', $this->start)
            ->where($field, '<=', $this->end)
            ->selectRaw("ceil((extract(epoch from {$field}) - ?) / ?) as step, count(*) as total", [
                $this->start->timestamp,
                $this->stepSeconds,
            ])
            ->groupBy('step')
            ->pluck('total', 'step');

        $counts = [];
        for ($step = 1; $step <= $this->steps; $step++) {
            $counts[] = $totals->get($step, 0);
        }

        return $counts;
    }

    public function occupancy(): array
    {
        $rows = DB::select(
            <<<'SQL'
                WITH samples AS (
                    SELECT ?::timestamptz - i * ?::int * interval '1 second' AS moment
                    FROM generate_series(0, ?::int - 1) i
                ), availability AS (
                    SELECT samples.moment, s.id, b.id IS NOT NULL AS occupied,
                        NOT s.is_active OR NOT p.is_active OR EXISTS (
                            SELECT 1 FROM space_blocks AS block
                            WHERE block.parking_space_id = s.id AND block.starts_at <= samples.moment
                                AND (block.ends_at IS NULL OR block.ends_at > samples.moment)
                                AND (block.released_at IS NULL OR block.released_at > samples.moment)
                        ) AS closed
                    FROM samples
                    LEFT JOIN parking_spaces s ON s.created_at IS NULL OR s.created_at <= samples.moment AT TIME ZONE 'UTC'
                    LEFT JOIN parkings p ON p.id = s.parking_id
                    LEFT JOIN bookings b ON b.parking_space_id = s.id
                        AND b.starts_at <= samples.moment AND b.ends_at > samples.moment
                        AND (b.status IN ('held', 'confirmed') OR b.cancelled_at > samples.moment)
                )
                SELECT count(DISTINCT id) FILTER (WHERE occupied AND NOT closed) AS busy,
                       count(DISTINCT id) FILTER (WHERE NOT occupied AND NOT closed) AS free,
                       count(DISTINCT id) FILTER (WHERE closed) AS blocked
                FROM availability GROUP BY moment ORDER BY moment
            SQL,
            [$this->end->toIso8601String(), $this->stepSeconds, $this->steps],
        );

        return [
            'Занято' => array_column($rows, 'busy'),
            'Свободно' => array_column($rows, 'free'),
            'Недоступно' => array_column($rows, 'blocked'),
        ];
    }
}
