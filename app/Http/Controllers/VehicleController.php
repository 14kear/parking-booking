<?php

namespace App\Http\Controllers;

use App\Http\Requests\VehicleRequest;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VehicleController extends Controller
{
    public function index(Request $request): View
    {
        $vehicles = Vehicle::with('user')
            ->when(! $request->user()->isStaff(), fn ($query) => $query->where('user_id', $request->user()->id))
            ->when($request->boolean('pending') && $request->user()->isStaff(), fn ($query) => $query->where('accessibility_status', 'pending'))
            ->orderByDesc('id')->paginate(15)->withQueryString();

        return view('vehicles.index', compact('vehicles'));
    }

    public function create(): View
    {
        return view('vehicles.form', ['vehicle' => new Vehicle]);
    }

    public function store(VehicleRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $owner = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $vehicle = $owner->vehicles()->make($request->safe()->only(['plate', 'brand', 'model']));
            $vehicle->accessibility_status = $request->boolean('accessibility_requested') ? 'pending' : 'none';
            $vehicle->save();
        });

        return to_route('vehicles.index')->with('success', 'Автомобиль добавлен');
    }

    public function edit(Vehicle $vehicle): View
    {
        Gate::authorize('manage-vehicle', $vehicle);

        return view('vehicles.form', compact('vehicle'));
    }

    public function update(VehicleRequest $request, Vehicle $vehicle): RedirectResponse
    {
        DB::transaction(function () use ($request, $vehicle) {
            User::whereKey($vehicle->user_id)->lockForUpdate()->firstOrFail();
            $vehicle = Vehicle::whereKey($vehicle->id)->lockForUpdate()->firstOrFail();
            $plateChanged = $vehicle->plate !== $request->validated('plate');
            $requested = $request->boolean('accessibility_requested');
            $status = ! $requested ? 'none' : (($vehicle->accessibility_status === 'approved' && ! $plateChanged) ? 'approved' : 'pending');
            if (($plateChanged || $status !== $vehicle->accessibility_status)
                && $vehicle->bookings()->where('status', 'confirmed')->where('ends_at', '>', now())->exists()) {
                throw ValidationException::withMessages(['plate' => 'Сначала отмените будущие брони и завершите текущие, затем меняйте номер или допуск']);
            }
            $vehicle->fill($request->safe()->only(['plate', 'brand', 'model']));
            $vehicle->accessibility_status = $status;
            $vehicle->save();
        }, 3);

        return to_route('vehicles.index')->with('success', 'Автомобиль обновлён');
    }

    public function review(Request $request, Vehicle $vehicle): RedirectResponse
    {
        Gate::authorize('review-accessibility');
        $data = $request->validate(['accessibility_status' => ['required', Rule::in(['approved', 'none'])]]);
        DB::transaction(function () use ($vehicle, $data) {
            User::whereKey($vehicle->user_id)->lockForUpdate()->firstOrFail();
            $vehicle = Vehicle::whereKey($vehicle->id)->lockForUpdate()->firstOrFail();
            if ($data['accessibility_status'] === 'none'
                && $vehicle->bookings()->where('status', 'confirmed')->where('ends_at', '>', now())
                    ->whereHas('parkingSpace', fn ($query) => $query->where('is_accessible', true))->exists()) {
                throw ValidationException::withMessages(['vehicle' => 'Сначала отмените брони специальных мест, затем отзывайте допуск']);
            }
            $vehicle->accessibility_status = $data['accessibility_status'];
            $vehicle->save();
        }, 3);

        return back()->with('success', 'Статус допуска обновлён');
    }

    public function destroy(Vehicle $vehicle): RedirectResponse
    {
        Gate::authorize('manage-vehicle', $vehicle);
        DB::transaction(function () use ($vehicle) {
            User::whereKey($vehicle->user_id)->lockForUpdate()->firstOrFail();
            $vehicle = Vehicle::whereKey($vehicle->id)->lockForUpdate()->firstOrFail();
            if ($vehicle->bookings()->exists()) {
                throw ValidationException::withMessages(['vehicle' => 'Автомобиль связан с историей бронирований и не может быть удалён']);
            }
            $vehicle->delete();
        });

        return to_route('vehicles.index')->with('success', 'Автомобиль удалён');
    }
}
