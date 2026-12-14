<?php

namespace App\Http\Controllers;

use App\Models\AdditionalService;
use App\Models\AuditLog;
use App\Models\Parking;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Services\ReservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReservationController extends Controller
{
    public function __construct(private ReservationService $service) {}

    public function create(Request $request): RedirectResponse
    {
        $id = $request->integer('parking') ?: Parking::where('is_active', true)->orderBy('id')->value('id');

        return $id
            ? to_route('map', $id)
            : to_route('parkings.index')->withErrors(['parking' => 'Пока нет открытых парковок']);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            Gate::authorize('use-booking');
        }
        $data = $request->validate([
            'parking_id' => ['nullable', 'integer'],
            'spaces' => ['required_without:parking_space_id', 'array', 'min:1', 'max:30'],
            'spaces.*' => ['required', 'integer', 'distinct'],
            'parking_space_id' => ['required_without:spaces', 'integer'],
            'vehicles' => ['nullable', 'array', 'max:30'],
            'vehicles.*' => ['nullable', 'integer'],
            'vehicle_id' => [$user ? 'required' : 'nullable', 'integer'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'request_token' => ['required', 'uuid'],
            'guest_name' => [$user ? 'nullable' : 'required', 'string', 'max:100'],
            'guest_phone' => [$user ? 'nullable' : 'required', 'string', 'regex:/^\+?[0-9][0-9 ()-]{6,20}$/'],
            'proof' => [
                'nullable',
                'image',
                'mimes:jpeg,png,webp',
                'max:4096',
                'dimensions:max_width=5000,max_height=5000',
            ],
            'services' => ['nullable', 'array', 'max:20'],
            'services.*' => ['integer', 'distinct'],
            'comment' => ['nullable', 'string', 'max:500'],
            'desired_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'service_space' => ['nullable', 'integer'],
        ]);
        [$reservation, $code] = $this->service->create($user, $data, $request->session()->getId());
        if (! $user && $code) {
            $request->session()->put('guest_access.'.$reservation->id, true);
            $request->session()->flash('guest_code', $code);
        }

        return to_route('reservations.show', $reservation->number);
    }

    public function lookup(Request $request): RedirectResponse
    {
        $data = $request->validate(['number' => 'required|uuid', 'code' => 'required|string|max:64']);
        $reservation = Reservation::whereNull('user_id')->where('number', $data['number'])->first();
        if (! $reservation || ! Hash::check($data['code'], $reservation->guest_secret)) {
            return back()->withErrors(['code' => 'Проверьте номер и код доступа']);
        }
        $request->session()->put('guest_access.'.$reservation->id, true);

        return to_route('reservations.show', $reservation->number);
    }

    public function show(Reservation $reservation): View
    {
        $this->service->expire();
        $reservation->refresh()->load('items.parkingSpace.parking', 'items.orders.service', 'payment');
        $attempts = DB::table('payment_attempts')
            ->where('payment_id', $reservation->payment?->id)
            ->orderByDesc('id')
            ->get();

        return view('reservations.show', [
            'reservation' => $reservation,
            'attempts' => $attempts,
            'services' => AdditionalService::where('active', true)->get(),
            'parkingSpaces' => $reservation->items
                ->firstOrFail()
                ->parkingSpace->parking->spaces()
                ->where('is_active', true)
                ->when(! $reservation->user_id, fn ($q) => $q->where('is_accessible', false))
                ->orderBy('id')
                ->get(),
            'vehicles' => Vehicle::where('user_id', $reservation->user_id)->orderBy('plate')->get(),
        ]);
    }

    public function pay(Request $request, Reservation $reservation): RedirectResponse
    {
        $result = $request->validate(['result' => ['required', Rule::in(['success', 'fail'])]])['result'];
        $paid = $this->service->pay($reservation, $result === 'success');

        return back()->with(
            'success',
            $paid ? 'Оплата проведена' : 'Платёж отклонён. Можно повторить до истечения резерва',
        );
    }

    public function cancel(Request $request, Reservation $reservation): RedirectResponse
    {
        $this->service->cancel($reservation, $request->user());

        return back()->with('success', 'Бронь отменена');
    }

    public function revise(Request $request, Reservation $reservation): RedirectResponse
    {
        $data = $request->validate([
            'starts_at' => 'required|date_format:Y-m-d\TH:i',
            'ends_at' => 'required|date_format:Y-m-d\TH:i',
            'request_token' => 'required|uuid',
            'spaces' => 'required|array|min:1|max:30',
            'spaces.*' => 'integer|distinct',
            'vehicles' => 'nullable|array',
            'vehicles.*' => 'nullable|integer',
            'vehicle_id' => 'nullable|integer',
        ]);
        $this->service->expire();
        [$new, $code] = DB::transaction(function () use ($reservation, $request, $data) {
            $reservation = Reservation::lockForUpdate()->findOrFail($reservation->id);
            if (
                ! in_array($reservation->state, ['review', 'confirmation', 'payment', 'paid'], true) ||
                $reservation->items()->firstOrFail()->starts_at->lte(now())
            ) {
                throw ValidationException::withMessages([
                    'reservation' => 'Изменить можно только будущую бронь',
                ]);
            }
            $owner = $reservation->user;
            $this->service->cancel($reservation, $request->user());
            $data['vehicles'] = collect($data['vehicles'] ?? [])
                ->only($data['spaces'])
                ->all();
            $result = $this->service->create(
                $owner,
                $data + [
                    'guest_name' => $reservation->guest_name,
                    'guest_phone' => $reservation->guest_phone,
                ],
                $request->session()->getId(),
            );
            AuditLog::record(
                'Переоформление бронирования',
                $reservation,
                (string) $reservation->number,
                (string) $result[0]->number,
            );

            return $result;
        }, 3);
        if ($code) {
            $request->session()->put('guest_access.'.$new->id, true);
            $request->session()->flash('guest_code', $code);
        }

        return to_route('reservations.show', $new->number)->with(
            'success',
            'Период обновлён. Проверьте новую заявку',
        );
    }

    public function decision(Request $request, Reservation $reservation): RedirectResponse
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject']);
        $this->service->decide($reservation, $data['decision'] === 'approve');

        return back()->with('success', 'Решение сохранено');
    }

    public function payments(Request $request): View
    {
        $this->service->expire();
        $query = Payment::with('reservation.user');
        if (! $request->user()->isManager()) {
            $query->whereHas('reservation', fn ($q) => $q->where('user_id', $request->user()->id));
        }

        return view('reservations.payments', ['payments' => $query->latest('id')->paginate(20)]);
    }
}
