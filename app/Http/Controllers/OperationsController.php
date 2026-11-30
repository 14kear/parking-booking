<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Parking;
use App\Models\ParkingSpace;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Models\SpaceBlock;
use App\Models\User;
use App\Models\Vehicle;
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
    public function dashboard(ReservationService $service): View
    {
        $service->expire();
        $now = now();
        $activeBlocks = SpaceBlock::whereNull('released_at')->where('starts_at', '<=', $now)
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now));
        $blocked = ParkingSpace::where('is_active', false)->orWhereHas('parking', fn ($q) => $q->where('is_active', false))
            ->orWhereIn('id', $activeBlocks->select('parking_space_id'))->pluck('id');
        $occupied = Booking::whereIn('status', ['confirmed', 'held'])->where('starts_at', '<=', $now)->where('ends_at', '>', $now);
        $confirmed = (clone $occupied)->where('status', 'confirmed');
        $activeReservations = (clone $confirmed)->whereNull('reservation_id')->count()
            + (clone $confirmed)->distinct()->count('reservation_id');
        $reserved = (clone $occupied)->whereNotIn('parking_space_id', $blocked)->distinct()->count('parking_space_id');
        $spaces = ParkingSpace::count();
        $metrics = ['Парковки' => Parking::count(),
            'Всего мест' => $spaces,
            'Свободно сейчас' => $spaces - $blocked->count() - $reserved,
            'Зарезервировано и занято' => $reserved,
            'Недоступно сейчас' => $blocked->count(),
            'Активные брони' => $activeReservations,
            'Ожидают проверки' => Vehicle::where('accessibility_status', 'pending')->count() + User::where('resident_status', 'pending')->count() + Reservation::where('state', 'confirmation')->count(),
            'Ожидают оплаты' => Reservation::where('state', 'payment')->count(),
            'Услуги в работе' => ServiceOrder::whereIn('status', ['accepted', 'working'])->count(),
            'Успешные оплаты, ₽' => Payment::whereIn('status', ['paid', 'refunded'])->sum('amount')];

        return view('operations.dashboard', compact('metrics'));
    }

    public function reservations(Request $request, ReservationService $service): View
    {
        $service->expire();
        $reservations = Reservation::with('items.parkingSpace.parking')->when($request->boolean('groups'), fn ($q) => $q->has('items', '>', 1))->latest('id')->paginate(20)->withQueryString();

        return view('operations.reservations', ['reservations' => $reservations]);
    }

    public function audit(): View
    {
        return view('operations.audit', ['logs' => AuditLog::with('actor')->latest('id')->paginate(30)]);
    }

    public function settings(): View
    {
        return view('operations.settings', ['settings' => DB::table('parking_settings')->find(1)]);
    }

    public function configure(Request $request): RedirectResponse
    {
        $data = $request->validate(['discount' => 'required|integer|between:0,100', 'hold_minutes' => 'required|integer|between:1,1440', 'city' => 'required|string|max:100', 'country' => 'required|string|max:100']);
        DB::table('parking_settings')->where('id', 1)->update($data);

        return back()->with('success', 'Настройки сохранены');
    }

    public function spaces(): View
    {
        return view('operations.spaces', ['parkings' => Parking::withCount('spaces')->orderBy('name')->paginate(30)]);
    }

    public function blocks(ParkingSpace $space): View
    {
        return view('operations.blocks', ['space' => $space, 'blocks' => SpaceBlock::where('parking_space_id', $space->id)->latest('id')->get()]);
    }

    public function block(Request $request, ParkingSpace $space): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', Rule::in(SpaceBlock::REASONS)], 'detail' => 'required_if:reason,Другая причина|nullable|string|max:120', 'starts_at' => 'nullable|date_format:Y-m-d\TH:i', 'ends_at' => 'nullable|date_format:Y-m-d\TH:i']);
        $tz = config('parking.timezone');
        $start = empty($data['starts_at']) ? now() : CarbonImmutable::parse($data['starts_at'], $tz)->utc();
        $end = empty($data['ends_at']) ? null : CarbonImmutable::parse($data['ends_at'], $tz)->utc();
        if ($end && ($end <= $start || $end <= now())) {
            throw ValidationException::withMessages(['ends_at' => 'Проверьте период закрытия']);
        }
        DB::transaction(function () use ($data, $space, $request, $start, $end) {
            Parking::lockForUpdate()->findOrFail($space->parking_id);
            $conflict = Booking::where('parking_space_id', $space->id)->whereIn('status', ['confirmed', 'held'])->where('ends_at', '>', $start)
                ->when($end, fn ($q) => $q->where('starts_at', '<', $end))->first();
            if ($conflict) {
                throw ValidationException::withMessages(['period' => 'На этот период есть бронь №'.$conflict->id.'. Согласуйте отмену с клиентом или выберите другой период']);
            }
            $reason = $data['reason'] === 'Другая причина' ? $data['detail'] : $data['reason'];
            SpaceBlock::create(['parking_space_id' => $space->id, 'user_id' => $request->user()->id, 'starts_at' => $start, 'ends_at' => $end, 'reason' => $reason]);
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
