<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Parking;
use App\Models\ParkingSpace;
use App\Models\Reservation;
use App\Models\SpaceBlock;
use App\Models\User;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OperationsController extends Controller
{
    public function reservations(Request $request, ReservationService $service): View
    {
        $service->expire();
        $state = $request->validate(['state' => 'nullable|in:confirmation,payment'])['state'] ?? null;
        $reservations = Reservation::with('items.parkingSpace.parking', 'user')
            ->when($state, fn ($query) => $query->where('state', $state))
            ->when($request->boolean('groups'), fn ($query) => $query->has('items', '>', 1))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('operations.reservations', ['reservations' => $reservations]);
    }

    public function audit(): View
    {
        return view('operations.audit', ['logs' => AuditLog::with('actor')->latest('id')->paginate(30)]);
    }

    public function settings(Request $request): View
    {
        $search = $request->validate(['q' => 'nullable|string|max:100'])['q'] ?? '';
        $clients = User::where('role', 'client')
            ->when(
                $search !== '',
                fn ($query) => $query->where(
                    fn ($q) => $q->where('name', 'ilike', "%$search%")->orWhere('email', 'ilike', "%$search%"),
                ),
            )
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(12)
            ->withQueryString();

        return view('operations.settings', [
            'settings' => DB::table('parking_settings')->find(1),
            'clients' => $clients,
        ]);
    }

    public function discount(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['personal_discount' => 'required|integer|between:0,100']);
        DB::transaction(function () use ($user, $data) {
            $client = User::where('role', 'client')->lockForUpdate()->findOrFail($user->id);
            $old = $client->personal_discount;
            $client->personal_discount = (int) $data['personal_discount'];
            if ($client->isDirty('personal_discount')) {
                $client->save();
                AuditLog::record(
                    'Персональная скидка',
                    $client,
                    $old.'%',
                    $client->personal_discount.'%',
                );
            }
        });

        return back()->with('success', 'Персональная скидка обновлена');
    }

    public function configure(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'discount' => 'required|integer|between:0,100',
            'hold_minutes' => 'required|integer|between:1,1440',
            'city' => 'required|string|max:100',
            'country' => 'required|string|max:100',
        ]);
        DB::table('parking_settings')->where('id', 1)->update($data);

        return back()->with('success', 'Настройки сохранены');
    }

    public function spaces(): View
    {
        return view('operations.spaces', [
            'parkings' => Parking::withCount('spaces')->orderBy('name')->paginate(30),
        ]);
    }

    public function blocks(ParkingSpace $space): View
    {
        return view('operations.blocks', [
            'space' => $space,
            'blocks' => SpaceBlock::where('parking_space_id', $space->id)->latest('id')->get(),
        ]);
    }

    public function block(Request $request, ParkingSpace $space): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(SpaceBlock::REASONS)],
            'detail' => 'required_if:reason,Другая причина|nullable|string|max:120',
            'starts_at' => 'nullable|date_format:Y-m-d\TH:i',
            'ends_at' => 'nullable|date_format:Y-m-d\TH:i',
        ]);
        $tz = config('parking.timezone');
        $start = empty($data['starts_at']) ? now() : CarbonImmutable::parse($data['starts_at'], $tz)->utc();
        $end = empty($data['ends_at']) ? null : CarbonImmutable::parse($data['ends_at'], $tz)->utc();
        if ($end && ($end <= $start || $end <= now())) {
            throw ValidationException::withMessages(['ends_at' => 'Проверьте период закрытия']);
        }
        DB::transaction(function () use ($data, $space, $request, $start, $end) {
            Parking::lockForUpdate()->findOrFail($space->parking_id);
            $conflict = Booking::where('parking_space_id', $space->id)
                ->whereIn('status', ['confirmed', 'held'])
                ->where('ends_at', '>', $start)
                ->when($end, fn ($q) => $q->where('starts_at', '<', $end))
                ->first();
            if ($conflict) {
                throw ValidationException::withMessages([
                    'period' => 'На этот период есть бронь №'.
                        $conflict->id.
                        '. Согласуйте отмену с клиентом или выберите другой период',
                ]);
            }
            $reason = $data['reason'] === 'Другая причина' ? $data['detail'] : $data['reason'];
            SpaceBlock::create([
                'parking_space_id' => $space->id,
                'user_id' => $request->user()->id,
                'starts_at' => $start,
                'ends_at' => $end,
                'reason' => $reason,
            ]);
            AuditLog::record('Закрытие места', $space, null, $reason);
        });

        return back()->with('success', 'Период закрытия сохранён');
    }

    public function unblock(SpaceBlock $block): RedirectResponse
    {
        DB::transaction(function () use ($block) {
            $block = SpaceBlock::lockForUpdate()->findOrFail($block->id);
            if (! $block->released_at) {
                $block->update(['released_at' => now()]);
                AuditLog::record('Снятие ограничения', $block, $block->reason, null);
            }
        });

        return back()->with('success', 'Ограничение снято');
    }
}
