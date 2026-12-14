<?php

namespace App\Http\Controllers;

use App\Http\Requests\VehicleRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ReservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VehicleController extends Controller
{
    public function index(Request $request): View
    {
        $query = Vehicle::with('user');
        if (! $request->user()->isManager()) {
            $query->where('user_id', $request->user()->id);
        } elseif ($request->boolean('pending')) {
            $query->where('accessibility_status', 'pending');
        }
        $vehicles = $query->latest('id')->paginate(15)->withQueryString();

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
            $vehicle->accessibility_status = $request->boolean('accessibility_requested')
                ? 'pending'
                : 'none';
            $this->attachProof($request, $vehicle);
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
            $status = 'none';
            if ($requested) {
                $status = $vehicle->accessibility_status;
                if ($plateChanged || $request->hasFile('proof') || $status === 'none') {
                    $status = 'pending';
                }
            }
            if (
                ($plateChanged || $status !== $vehicle->accessibility_status) &&
                $vehicle
                    ->bookings()
                    ->whereIn('status', ['held', 'confirmed'])
                    ->where('ends_at', '>', now())
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'plate' => 'Сначала отмените будущие брони и завершите текущие, затем меняйте номер или допуск',
                ]);
            }
            $vehicle->fill($request->safe()->only(['plate', 'brand', 'model']));
            if ($vehicle->proof_path && (! $requested || $plateChanged) && ! $request->hasFile('proof')) {
                $previous = $vehicle->proof_path;
                DB::afterCommit(fn () => Storage::disk('local')->delete($previous));
                $vehicle->proof_path = null;
            }
            $this->attachProof($request, $vehicle);
            if ($status !== 'rejected') {
                $vehicle->review_reason = null;
            }
            $vehicle->accessibility_status = $status;
            $vehicle->save();
        }, 3);

        return to_route('vehicles.index')->with('success', 'Автомобиль обновлён');
    }

    private function attachProof(VehicleRequest $request, Vehicle $vehicle): void
    {
        if (! $request->boolean('accessibility_requested')) {
            return;
        }
        if ($request->hasFile('proof')) {
            $vehicle->saveProof($request->file('proof'));

            return;
        }
        $alreadyApproved = $vehicle->accessibility_status === 'approved' && ! $vehicle->isDirty('plate');
        if (! $vehicle->proof_path && ! $alreadyApproved) {
            throw ValidationException::withMessages(['proof' => 'Приложите фотографию для проверки допуска']);
        }
    }

    public function proof(Vehicle $vehicle)
    {
        Gate::authorize('review-accessibility');
        $disk = Storage::disk('local');
        abort_unless($vehicle->proof_path && $disk->exists($vehicle->proof_path), 404);

        return response()->file($disk->path($vehicle->proof_path), [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function review(Request $request, Vehicle $vehicle): RedirectResponse
    {
        Gate::authorize('review-accessibility');
        $data = $request->validate([
            'accessibility_status' => ['required', Rule::in(['approved', 'none', 'rejected'])],
            'reason' => 'required_if:accessibility_status,rejected|nullable|string|max:500',
        ]);
        DB::transaction(function () use ($vehicle, $data) {
            User::whereKey($vehicle->user_id)->lockForUpdate()->firstOrFail();
            $vehicle = Vehicle::whereKey($vehicle->id)->lockForUpdate()->firstOrFail();
            $old = $vehicle->accessibility_status;
            $decision = $data['accessibility_status'];
            if ($decision === 'approved' && ! $vehicle->proof_path) {
                throw ValidationException::withMessages([
                    'vehicle' => 'Для подтверждения нужно изображение. Попросите клиента дополнить заявку',
                ]);
            }
            $requiredStatus = $decision === 'none' ? 'approved' : 'pending';
            if ($old !== $requiredStatus) {
                throw ValidationException::withMessages(['vehicle' => 'Заявка уже обработана']);
            }
            if (
                $decision === 'none' &&
                $vehicle
                    ->bookings()
                    ->whereIn('status', ['held', 'confirmed'])
                    ->where('ends_at', '>', now())
                    ->whereHas('parkingSpace', fn ($query) => $query->where('is_accessible', true))
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'vehicle' => 'Сначала отмените брони специальных мест, затем отзывайте допуск',
                ]);
            }
            $vehicle->accessibility_status = $decision;
            $vehicle->review_reason = $data['reason'] ?? null;
            $vehicle->save();
            app(ReservationService::class)->vehicleReviewed($vehicle, $decision === 'approved');
            AuditLog::record('Проверка допуска', $vehicle, $old, $decision);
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
                throw ValidationException::withMessages([
                    'vehicle' => 'Автомобиль связан с историей бронирований и не может быть удалён',
                ]);
            }
            $path = $vehicle->proof_path;
            $vehicle->delete();
            if ($path) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($path));
            }
        });

        return to_route('vehicles.index')->with('success', 'Автомобиль удалён');
    }
}
