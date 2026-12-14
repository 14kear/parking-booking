<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Parking;
use App\Models\ParkingSpace;
use App\Models\SpaceBlock;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function period(string $startsAt, string $endsAt): array
    {
        Validator::make(
            ['starts_at' => $startsAt, 'ends_at' => $endsAt],
            [
                'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
                'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            ],
        )->validate();

        $start = CarbonImmutable::createFromFormat(
            '!Y-m-d\TH:i',
            $startsAt,
            config('parking.timezone'),
        )->utc();
        $end = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $endsAt, config('parking.timezone'))->utc();
        if ($start->lt(now())) {
            throw ValidationException::withMessages([
                'starts_at' => 'Начало бронирования должно быть в будущем',
            ]);
        }
        $minutes = (int) $start->diffInMinutes($end);
        if ($minutes < config('parking.minimum_minutes')) {
            throw ValidationException::withMessages(['ends_at' => 'Минимальная длительность — 30 минут']);
        }
        if ($minutes > config('parking.maximum_days') * 1440) {
            throw ValidationException::withMessages([
                'ends_at' => 'Максимальная длительность одной брони — 30 дней',
            ]);
        }

        return [$start, $end];
    }

    public static function cents(string $amount): int
    {
        [$rubles, $kopecks] = array_pad(explode('.', $amount), 2, '0');

        return (int) $rubles * 100 + (int) str_pad($kopecks, 2, '0');
    }

    public static function money(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    public function price(string $hourlyRate, CarbonImmutable $start, CarbonImmutable $end): string
    {
        $cents = self::cents($hourlyRate);
        $minutes = (int) $start->diffInMinutes($end);
        $total = intdiv($cents * $minutes + 59, 60);

        return self::money($total);
    }

    public function update(User $actor, Booking $existing, array $data): Booking
    {
        Gate::forUser($actor)->authorize('manage-booking', $existing);
        if ($existing->reservation_id) {
            throw ValidationException::withMessages(['booking' => 'Изменяйте всю заявку из её карточки']);
        }
        try {
            return DB::transaction(function () use ($data, $existing) {
                $owner = User::whereKey($existing->user_id)->lockForUpdate()->firstOrFail();
                $booking = Booking::lockForUpdate()->findOrFail($existing->id);
                if ($booking->status !== 'confirmed' || $booking->starts_at->lte(now())) {
                    throw ValidationException::withMessages([
                        'booking' => 'Изменить можно только будущую подтверждённую бронь',
                    ]);
                }
                if ($booking->version !== (int) $data['version']) {
                    throw ValidationException::withMessages([
                        'booking' => 'Бронь уже изменена. Обновите страницу',
                    ]);
                }
                [$start, $end] = $this->period($data['starts_at'], $data['ends_at']);
                $hasOrders = $booking
                    ->orders()
                    ->whereNotIn('status', ['done', 'cancelled'])
                    ->exists();
                if ($hasOrders) {
                    throw ValidationException::withMessages([
                        'booking' => 'Сначала отмените заказанные услуги, затем измените бронь',
                    ]);
                }
                $candidate = ParkingSpace::find($data['parking_space_id']);
                if (! $candidate) {
                    throw ValidationException::withMessages([
                        'parking_space_id' => 'Выбранное место больше не существует',
                    ]);
                }
                $parking = Parking::whereKey($candidate->parking_id)->lockForUpdate()->firstOrFail();
                $vehicle = $owner->vehicles()->whereKey($data['vehicle_id'])->lockForUpdate()->first();
                $space = $parking->spaces()->whereKey($candidate->id)->lockForUpdate()->first();
                if (! $vehicle) {
                    throw ValidationException::withMessages([
                        'vehicle_id' => 'Выберите автомобиль из аккаунта клиента',
                    ]);
                }
                if (! $space || ! $parking->is_active || ! $space->is_active) {
                    throw ValidationException::withMessages([
                        'parking_space_id' => 'Место закрыто для новых бронирований',
                    ]);
                }
                if (SpaceBlock::overlapping($start, $end)->where('parking_space_id', $space->id)->exists()) {
                    throw ValidationException::withMessages([
                        'parking_space_id' => 'Место закрыто на выбранный период',
                    ]);
                }
                if ($space->is_accessible && $vehicle->accessibility_status !== 'approved') {
                    throw ValidationException::withMessages([
                        'parking_space_id' => 'Для этого места нужен подтверждённый допуск автомобиля',
                    ]);
                }

                $conflicts = Booking::occupied($start, $end)->where('id', '!=', $booking->id);
                if ((clone $conflicts)->where('parking_space_id', $space->id)->exists()) {
                    throw ValidationException::withMessages([
                        'parking_space_id' => 'Это место уже занято в выбранный период. Выберите другое',
                    ]);
                }
                if ((clone $conflicts)->where('vehicle_id', $vehicle->id)->exists()) {
                    throw ValidationException::withMessages([
                        'vehicle_id' => 'У автомобиля уже есть бронь на это время',
                    ]);
                }

                $booking->user_id = $owner->id;
                $booking->vehicle_id = $vehicle->id;
                $booking->parking_space_id = $space->id;
                $booking->plate_snapshot = $vehicle->plate;
                $booking->starts_at = $start;
                $booking->ends_at = $end;
                $booking->hourly_rate = $space->hourly_rate;
                $booking->total_price = $this->price($space->hourly_rate, $start, $end);
                $booking->status = 'confirmed';
                $booking->version++;
                $previousVersion = $booking->getOriginal('version');
                $booking->save();
                AuditLog::record(
                    'Изменение бронирования',
                    $booking,
                    (string) $previousVersion,
                    (string) $booking->version,
                );

                return $booking;
            }, 3);
        } catch (QueryException $error) {
            if ($error->getCode() === '23P01') {
                throw ValidationException::withMessages([
                    'parking_space_id' => 'Место или автомобиль уже забронированы на это время. Обновите поиск',
                ]);
            }
            throw $error;
        }
    }

    public function cancel(User $actor, Booking $booking): void
    {
        Gate::forUser($actor)->authorize('manage-booking', $booking);
        DB::transaction(function () use ($actor, $booking) {
            User::whereKey($booking->user_id)->lockForUpdate()->firstOrFail();
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'cancelled') {
                return;
            }
            if ($locked->ends_at->lte(now()) || (! $actor->isManager() && $locked->starts_at->lte(now()))) {
                throw ValidationException::withMessages([
                    'booking' => 'Самостоятельная отмена доступна только до начала брони. Обратитесь к менеджеру',
                ]);
            }
            $locked->status = 'cancelled';
            $locked->cancelled_at = now();
            $locked->version++;
            $locked->save();
            $locked
                ->orders()
                ->whereNotIn('status', ['done', 'cancelled'])
                ->update(['status' => 'cancelled']);
            AuditLog::record('Отмена бронирования', $locked, 'confirmed', 'cancelled');
        }, 3);
    }
}
