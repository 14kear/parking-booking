<?php

namespace App\Http\Controllers;

use App\Http\Requests\ParkingSpaceRequest;
use App\Models\Parking;
use App\Models\ParkingSpace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ParkingSpaceController extends Controller
{
    public function index(Parking $parking): View
    {
        return view('spaces.index', ['parking' => $parking, 'spaces' => $parking->spaces()->orderBy('floor')->orderBy('number')->paginate(20)]);
    }

    public function create(Parking $parking): View
    {
        $floor = match ($parking->type) {
            'underground' => -1, 'multilevel' => 1, default => 0
        };

        return view('spaces.form', ['parking' => $parking, 'space' => new ParkingSpace(['floor' => $floor, 'hourly_rate' => '100.00', 'is_active' => true, 'is_accessible' => false])]);
    }

    public function store(ParkingSpaceRequest $request, Parking $parking): RedirectResponse
    {
        DB::transaction(function () use ($request, $parking) {
            $locked = Parking::whereKey($parking->id)->lockForUpdate()->firstOrFail();
            if ($locked->type !== $parking->type) {
                throw ValidationException::withMessages(['floor' => 'Тип парковки изменён. Обновите страницу']);
            }
            $locked->spaces()->create($request->validated());
        });

        return to_route('parkings.spaces.index', $parking)->with('success', 'Место добавлено');
    }

    public function edit(Parking $parking, ParkingSpace $space): View
    {
        return view('spaces.form', compact('parking', 'space'));
    }

    public function update(ParkingSpaceRequest $request, Parking $parking, ParkingSpace $space): RedirectResponse
    {
        DB::transaction(function () use ($request, $parking, $space) {
            Parking::whereKey($parking->id)->lockForUpdate()->firstOrFail();
            $space = ParkingSpace::whereKey($space->id)->lockForUpdate()->firstOrFail();
            if ($space->is_accessible !== $request->boolean('is_accessible')
                && $space->bookings()->where('status', 'confirmed')->where('ends_at', '>', now())->exists()) {
                throw ValidationException::withMessages(['is_accessible' => 'Нельзя менять назначение места, пока есть действующие или будущие брони']);
            }
            $space->update($request->validated());
        }, 3);

        return to_route('parkings.spaces.index', $parking)->with('success', 'Место обновлено');
    }

    public function destroy(Parking $parking, ParkingSpace $space): RedirectResponse
    {
        DB::transaction(function () use ($parking, $space) {
            Parking::whereKey($parking->id)->lockForUpdate()->firstOrFail();
            $space = ParkingSpace::whereKey($space->id)->lockForUpdate()->firstOrFail();
            if ($space->bookings()->exists()) {
                throw ValidationException::withMessages(['space' => 'У места есть история бронирований. Закройте его для новых броней вместо удаления']);
            }
            $space->delete();
        });

        return to_route('parkings.spaces.index', $parking)->with('success', 'Место удалено');
    }
}
