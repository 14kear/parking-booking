<?php

namespace App\Http\Controllers;

use App\Http\Requests\ParkingSpaceRequest;
use App\Models\AuditLog;
use App\Models\Parking;
use App\Models\ParkingSpace;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ParkingSpaceController extends Controller
{
    public function index(Parking $parking, ReservationService $reservations): View
    {
        $reservations->expire();
        $spaces = $parking->spaces()->orderBy('floor')->orderBy('number')->paginate(20);
        $time = CarbonImmutable::now();
        $free = $parking->is_active
            ? $parking
                ->spaces()
                ->whereKey($spaces->modelKeys())
                ->availableDuring($time, $time->addSecond(), false)
                ->pluck('id')
            : collect();

        return view('spaces.index', compact('parking', 'spaces', 'free'));
    }

    public function create(Parking $parking): View
    {
        $floor = match ($parking->type) {
            'underground' => -1,
            'multilevel' => 1,
            default => 0,
        };

        return view('spaces.form', [
            'parking' => $parking,
            'space' => new ParkingSpace([
                'floor' => $floor,
                'hourly_rate' => '100.00',
                'is_active' => true,
                'is_accessible' => false,
            ]),
        ]);
    }

    public function store(ParkingSpaceRequest $request, Parking $parking): RedirectResponse
    {
        DB::transaction(function () use ($request, $parking) {
            $locked = Parking::whereKey($parking->id)->lockForUpdate()->firstOrFail();
            if ($locked->type !== $parking->type) {
                throw ValidationException::withMessages([
                    'floor' => 'Тип парковки изменён. Обновите страницу',
                ]);
            }
            $space = $locked->spaces()->create($request->safe()->except('closure_reason'));
            if (! $space->is_active) {
                if (! $request->filled('closure_reason')) {
                    throw ValidationException::withMessages(['closure_reason' => 'Укажите причину закрытия']);
                }
                $space->closure_reason = $request->input('closure_reason');
                $space->save();
                AuditLog::record('Доступность места', $space, null, $space->closure_reason);
            }
        });

        return to_route('parkings.spaces.index', $parking)->with('success', 'Место добавлено');
    }

    public function edit(Parking $parking, ParkingSpace $space): View
    {
        return view('spaces.form', compact('parking', 'space'));
    }

    public function update(
        ParkingSpaceRequest $request,
        Parking $parking,
        ParkingSpace $space,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $parking, $space) {
            Parking::whereKey($parking->id)->lockForUpdate()->firstOrFail();
            $space = ParkingSpace::whereKey($space->id)->lockForUpdate()->firstOrFail();
            if (
                $space->is_accessible !== $request->boolean('is_accessible') &&
                $space
                    ->bookings()
                    ->whereIn('status', ['confirmed', 'held'])
                    ->where('ends_at', '>', now())
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'is_accessible' => 'Нельзя менять назначение места, пока есть действующие или будущие брони',
                ]);
            }
            if (
                $space->is_active &&
                ! $request->boolean('is_active') &&
                $space
                    ->bookings()
                    ->whereIn('status', ['held', 'confirmed'])
                    ->where('ends_at', '>', now())
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'is_active' => 'Есть действующие или будущие брони. Согласуйте перенос или отмену',
                ]);
            }
            $old = $space->is_active;
            if ($old && ! $request->boolean('is_active') && ! $request->filled('closure_reason')) {
                throw ValidationException::withMessages(['closure_reason' => 'Укажите причину закрытия']);
            }
            if ($old !== $request->boolean('is_active')) {
                $space->closure_reason = $request->boolean('is_active')
                    ? null
                    : $request->input('closure_reason');
            }
            $space->update($request->safe()->except('closure_reason'));
            if ($old !== $space->is_active) {
                AuditLog::record(
                    'Доступность места',
                    $space,
                    $old ? 'Открыто' : 'Закрыто',
                    $space->is_active ? 'Открыто' : $request->input('closure_reason'),
                );
            }
        }, 3);

        return to_route('parkings.spaces.index', $parking)->with('success', 'Место обновлено');
    }

    public function destroy(Parking $parking, ParkingSpace $space): RedirectResponse
    {
        DB::transaction(function () use ($parking, $space) {
            Parking::whereKey($parking->id)->lockForUpdate()->firstOrFail();
            $space = ParkingSpace::whereKey($space->id)->lockForUpdate()->firstOrFail();
            if ($space->bookings()->exists()) {
                throw ValidationException::withMessages([
                    'space' => 'У места есть история бронирований. Закройте его для новых броней вместо удаления',
                ]);
            }
            $space->delete();
        });

        return to_route('parkings.spaces.index', $parking)->with('success', 'Место удалено');
    }
}
