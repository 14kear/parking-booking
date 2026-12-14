<?php

namespace App\Http\Controllers;

use App\Http\Requests\ParkingRequest;
use App\Models\Parking;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ParkingController extends Controller
{
    public function index(Request $request, ReservationService $reservations): View
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(Parking::TYPES))],
            'q' => 'nullable|string|max:120',
        ]);
        $reservations->expire();
        $time = CarbonImmutable::now();
        $guest = ! $request->user();
        $parkings = Parking::withCount([
            'spaces',
            'spaces as accessible_spaces_count' => fn ($query) => $query->where('is_accessible', true),
            'spaces as free_count' => fn ($query) => $query->availableDuring(
                $time,
                $time->addSecond(),
                $guest,
            ),
        ])
            ->withMin(
                [
                    'spaces' => fn ($query) => $query
                        ->where('is_active', true)
                        ->when($guest, fn ($q) => $q->where('is_accessible', false)),
                ],
                'hourly_rate',
            )
            ->when($request->filled('type'), fn ($query) => $query->where('type', $filters['type']))
            ->when($request->filled('q'), function ($query) use ($filters) {
                $term = '%'.addcslashes($filters['q'], '\\%_').'%';
                $query->where(fn ($q) => $q->whereLike('name', $term)->orWhereLike('address', $term));
            })
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('parkings.index', ['parkings' => $parkings, 'types' => Parking::TYPES]);
    }

    public function create(): View
    {
        return view('parkings.form', [
            'parking' => new Parking(['is_active' => true]),
            'types' => Parking::TYPES,
        ]);
    }

    public function store(ParkingRequest $request): RedirectResponse
    {
        Parking::create($request->validated());

        return to_route('parkings.index')->with('success', 'Парковка создана');
    }

    public function edit(Parking $parking): View
    {
        return view('parkings.form', ['parking' => $parking, 'types' => Parking::TYPES]);
    }

    public function update(ParkingRequest $request, Parking $parking): RedirectResponse
    {
        DB::transaction(function () use ($request, $parking) {
            $parking = Parking::whereKey($parking->id)->lockForUpdate()->firstOrFail();
            if ($parking->type !== $request->validated('type') && $parking->spaces()->exists()) {
                throw ValidationException::withMessages([
                    'type' => 'Нельзя менять тип парковки с созданными местами',
                ]);
            }
            $parking->update($request->validated());
        }, 3);

        return to_route('parkings.index')->with('success', 'Парковка обновлена');
    }

    public function destroy(Parking $parking): RedirectResponse
    {
        DB::transaction(function () use ($parking) {
            $parking = Parking::whereKey($parking->id)->lockForUpdate()->firstOrFail();
            if ($parking->spaces()->exists()) {
                throw ValidationException::withMessages([
                    'parking' => 'Сначала удалите места парковки или закройте её для новых бронирований',
                ]);
            }
            $parking->delete();
        });

        return to_route('parkings.index')->with('success', 'Парковка удалена');
    }
}
