<?php

namespace App\Services;

use App\Models\AdditionalService;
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
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReservationService
{
    public function __construct(private BookingService $bookingService) {}

    public function expire(): void
    {
        Reservation::whereIn('state', Reservation::WAITING)
            ->where('expires_at', '<=', now())
            ->select('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::transaction(function () use ($row) {
                        $reservation = Reservation::lockForUpdate()->find($row->id);
                        if (
                            $reservation &&
                            in_array($reservation->state, Reservation::WAITING, true) &&
                            $reservation->expires_at->lte(now())
                        ) {
                            $this->release($reservation, 'expired');
                        }
                    }, 3);
                }
            });
    }

    private function reject(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }

    public function create(?User $user, array $data, string $sessionKey): array
    {
        $this->expire();
        [$start, $end] = $this->bookingService->period($data['starts_at'], $data['ends_at']);
        $ids = array_map('intval', $data['spaces'] ?? [$data['parking_space_id']]);
        sort($ids);
        $key = hash('sha256', ($user ? 'user'.$user->id : 'guest'.$sessionKey).$data['request_token']);
        $fingerprint = hash(
            'sha256',
            json_encode([
                $ids,
                $start,
                $end,
                $data['vehicle_id'] ?? null,
                $data['vehicles'] ?? [],
                $data['guest_name'] ?? null,
                $data['guest_phone'] ?? null,
                $data['services'] ?? [],
                $data['comment'] ?? null,
                $data['desired_at'] ?? null,
                $data['service_space'] ?? null,
            ]),
        );
        try {
            return DB::transaction(function () use ($user, $data, $ids, $key, $fingerprint, $start, $end) {
                if ($user) {
                    $user = User::lockForUpdate()->findOrFail($user->id);
                }
                $parkingId = ParkingSpace::whereKey($ids[0])->value('parking_id');
                $parking = Parking::lockForUpdate()->find($parkingId);
                if (
                    ! $parking ||
                    ! $parking->is_active ||
                    (isset($data['parking_id']) && $parking->id != (int) $data['parking_id'])
                ) {
                    $this->reject('parking_space_id', 'Выберите открытую парковку');
                }
                if ($previous = Reservation::where('request_key', $key)->first()) {
                    if ($previous->fingerprint !== $fingerprint) {
                        $this->reject('request_token', 'Форма уже использована с другими данными');
                    }

                    return [$previous, null];
                }
                $spaces = $this->availableSpaces($parking, $ids, $start, $end);
                $primary = $spaces->firstWhere('is_accessible', true) ?? $spaces->first();
                $vehicles = $this->vehiclesForSpaces($user, $data, $primary, $spaces);
                if (
                    Booking::occupied($start, $end)->whereIn('vehicle_id', $vehicles->pluck('id'))->exists()
                ) {
                    $this->reject('vehicle_id', 'У автомобиля есть бронь на это время');
                }
                $review = $this->needsReview($spaces, $vehicles, $data['proof'] ?? null, $primary);
                $settings = DB::table('parking_settings')->find(1);
                $discount = $user?->discountFor($settings) ?? 0;
                $prices = [];
                foreach ($spaces as $space) {
                    $prices[$space->id] = BookingService::cents(
                        $this->bookingService->price($space->hourly_rate, $start, $end),
                    );
                }
                $base = array_sum($prices);
                $saving = intdiv($base * $discount + 50, 100);
                $services = AdditionalService::where('active', true)
                    ->whereKey($data['services'] ?? [])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                if ($services->count() !== count($data['services'] ?? [])) {
                    $this->reject('services', 'Услуга больше недоступна');
                }
                $serviceSpace = (int) ($data['service_space'] ?? $primary->id);
                if ($services->isNotEmpty() && ! in_array($serviceSpace, $ids, true)) {
                    $this->reject('service_space', 'Выберите место услуги из своей брони');
                }
                $desired = isset($data['desired_at'])
                    ? CarbonImmutable::parse($data['desired_at'], config('parking.timezone'))->utc()
                    : $start;
                if (
                    $services->isNotEmpty() &&
                    ($desired < $start || $desired->addMinutes($services->max('duration_minutes'))->gt($end))
                ) {
                    $this->reject('desired_at', 'Укажите время услуги в пределах брони');
                }
                $total = $base - $saving;
                foreach ($services as $service) {
                    $total += BookingService::cents($service->price);
                }
                $pin = $user ? null : Str::upper(Str::random(12));
                $reservation = Reservation::create([
                    'number' => (string) Str::uuid(),
                    'user_id' => $user?->id,
                    'guest_name' => $user ? null : $data['guest_name'],
                    'guest_phone' => $user ? null : $data['guest_phone'],
                    'guest_secret' => $pin ? Hash::make($pin) : null,
                    'request_key' => $key,
                    'fingerprint' => $fingerprint,
                    'state' => $review ? 'review' : 'payment',
                    'expires_at' => now()->addMinutes($settings->hold_minutes)->min($start),
                    'base' => BookingService::money($base),
                    'discount_percent' => $discount,
                    'discount_amount' => BookingService::money($saving),
                    'total' => BookingService::money($total),
                ]);
                foreach ($spaces as $space) {
                    $item = $this->reserveSpace(
                        $reservation,
                        $space,
                        $vehicles->get($space->id),
                        $start,
                        $end,
                        $prices[$space->id],
                    );
                    if ($space->id === $serviceSpace) {
                        foreach ($services as $service) {
                            ServiceOrder::create([
                                'booking_id' => $item->id,
                                'additional_service_id' => $service->id,
                                'duration_minutes' => $service->duration_minutes,
                                'price' => $service->price,
                                'status' => 'waiting',
                                'prepaid' => true,
                                'desired_at' => $desired,
                                'comment' => $data['comment'] ?? null,
                            ]);
                        }
                    }
                }
                if (! $review) {
                    $this->openPayment($reservation);
                }
                AuditLog::record(
                    'Создание бронирования',
                    $reservation,
                    null,
                    Reservation::LABELS[$reservation->state],
                );

                return [$reservation, $pin];
            }, 3);
        } catch (QueryException $e) {
            if ($e->getCode() === '23P01') {
                $this->reject('parking_space_id', 'Выбранное место или автомобиль уже заняты');
            }
            if ($e->getCode() === '23505' && Reservation::where('request_key', $key)->exists()) {
                $this->reject('request_token', 'Эта форма уже обработана. Откройте сохранённую бронь');
            }
            throw $e;
        }
    }

    private function availableSpaces(
        Parking $parking,
        array $ids,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): ModelCollection {
        $spaces = $parking->spaces()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
        if (
            $spaces->count() !== count($ids) ||
            $spaces->contains('is_active', false) ||
            SpaceBlock::overlapping($start, $end)->whereIn('parking_space_id', $ids)->exists()
        ) {
            $this->reject('parking_space_id', 'Одно из выбранных мест недоступно');
        }
        if (Booking::occupied($start, $end)->whereIn('parking_space_id', $ids)->exists()) {
            $this->reject('parking_space_id', 'Место уже зарезервировано');
        }

        return $spaces;
    }

    private function reserveSpace(
        Reservation $reservation,
        ParkingSpace $space,
        ?Vehicle $vehicle,
        CarbonImmutable $start,
        CarbonImmutable $end,
        int $price,
    ): Booking {
        $item = new Booking;
        $item->reservation_id = $reservation->id;
        $item->user_id = $reservation->user_id;
        $item->vehicle_id = $vehicle?->id;
        $item->plate_snapshot = $vehicle?->plate;
        $item->parking_space_id = $space->id;
        $item->starts_at = $start;
        $item->ends_at = $end;
        $item->hourly_rate = $space->hourly_rate;
        $item->total_price = BookingService::money($price);
        $item->status = 'held';
        $item->request_token = (string) Str::uuid();
        $item->request_fingerprint = $reservation->fingerprint;
        $item->save();

        return $item;
    }

    private function vehiclesForSpaces(
        ?User $owner,
        array $data,
        ParkingSpace $primary,
        ModelCollection $spaces,
    ): Collection {
        if (! $owner) {
            return collect();
        }
        $selection = array_filter($data['vehicles'] ?? []);
        if (isset($data['vehicle_id'])) {
            $selection[$primary->id] = (int) $data['vehicle_id'];
        }
        if (empty($selection[$primary->id])) {
            $this->reject('vehicle_id', 'Выберите автомобиль для места '.$primary->number);
        }
        $available = $owner
            ->vehicles()
            ->whereKey(array_values($selection))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        if (
            $available->count() !== count($selection) ||
            array_diff(array_keys($selection), $spaces->modelKeys())
        ) {
            $this->reject(
                'vehicle_id',
                'Выберите свой автомобиль. Каждый автомобиль может занять только одно место',
            );
        }

        return collect($selection)->map(fn ($id) => $available->get($id));
    }

    private function needsReview(
        ModelCollection $spaces,
        Collection $vehicles,
        ?UploadedFile $proof,
        ParkingSpace $primary,
    ): bool {
        $review = false;
        foreach ($spaces->where('is_accessible', true) as $space) {
            $vehicle = $vehicles->get($space->id);
            if ($vehicle?->accessibility_status === 'approved') {
                continue;
            }
            if ($vehicle && $proof && $space->is($primary)) {
                $vehicle->saveProof($proof);
                $vehicle->accessibility_status = 'pending';
                $vehicle->review_reason = null;
                $vehicle->save();
                AuditLog::record('Заявка на допуск', $vehicle, null, 'pending');
            }
            if (! $vehicle || $vehicle->accessibility_status !== 'pending' || ! $vehicle->proof_path) {
                $this->reject(
                    'parking_space_id',
                    'Для каждого специального места выберите автомобиль с допуском или заявкой с изображением',
                );
            }
            $review = true;
        }

        return $review;
    }

    private function openPayment(Reservation $reservation): void
    {
        Payment::create([
            'reservation_id' => $reservation->id,
            'amount' => $reservation->total,
            'status' => 'pending',
        ]);
    }

    public function decide(Reservation $reservation, bool $approve): void
    {
        $this->expire();
        DB::transaction(function () use ($reservation, $approve) {
            $reservation = Reservation::lockForUpdate()->findOrFail($reservation->id);
            if ($reservation->state !== 'confirmation' || $reservation->expires_at->lte(now())) {
                $this->reject('reservation', 'Заявка больше не ожидает решения');
            }
            if (! $approve) {
                $this->release($reservation, 'rejected');

                return;
            }
            $reservation->update([
                'state' => 'payment',
                'expires_at' => now()
                    ->addMinutes(DB::table('parking_settings')->value('hold_minutes'))
                    ->min($reservation->items()->firstOrFail()->starts_at),
            ]);
            $this->openPayment($reservation);
            AuditLog::record('Подтверждение заявки', $reservation, 'Ожидает подтверждения', 'Ожидает оплаты');
        }, 3);
    }

    public function vehicleReviewed(Vehicle $vehicle, bool $approved): void
    {
        $reservations = Reservation::where('state', 'review')
            ->whereHas(
                'items',
                fn ($items) => $items
                    ->where('vehicle_id', $vehicle->id)
                    ->whereHas('parkingSpace', fn ($spaces) => $spaces->where('is_accessible', true)),
            )
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($reservations as $reservation) {
            if ($reservation->expires_at->lte(now())) {
                $this->release($reservation, 'expired');
            } elseif (! $approved) {
                $this->release($reservation, 'rejected');
            } else {
                $awaitingReview = $reservation
                    ->items()
                    ->whereHas('parkingSpace', fn ($spaces) => $spaces->where('is_accessible', true))
                    ->whereHas(
                        'vehicle',
                        fn ($vehicles) => $vehicles->where('accessibility_status', '!=', 'approved'),
                    )
                    ->exists();
                if ($awaitingReview) {
                    continue;
                }
                $reservation->update(['state' => 'confirmation']);
                AuditLog::record(
                    'Допуск для брони подтверждён',
                    $reservation,
                    'Ожидает проверки',
                    'Ожидает подтверждения',
                );
            }
        }
    }

    public function pay(Reservation $reservation, bool $success): bool
    {
        $this->expire();

        return DB::transaction(function () use ($reservation, $success) {
            $reservation = Reservation::lockForUpdate()->findOrFail($reservation->id);
            if ($reservation->state === 'paid') {
                return true;
            }
            if ($reservation->state !== 'payment' || $reservation->expires_at->lte(now())) {
                $this->reject('payment', 'Оплата этой брони недоступна');
            }
            $payment = $reservation->payment()->lockForUpdate()->firstOrFail();
            DB::table('payment_attempts')->insert([
                'payment_id' => $payment->id,
                'success' => $success,
                'created_at' => now(),
            ]);
            AuditLog::record('Попытка оплаты', $payment, null, $success ? 'Успешно' : 'Отклонена');
            if ($success) {
                $payment->update(['status' => 'paid', 'completed_at' => now()]);
                $reservation->update(['state' => 'paid', 'expires_at' => null]);
                $reservation->items()->update(['status' => 'confirmed']);
                ServiceOrder::whereIn('booking_id', $reservation->items()->select('id'))
                    ->where('status', 'waiting')
                    ->orderBy('id')
                    ->pluck('id')
                    ->each(fn ($id) => app(ServiceDispatcher::class)->dispatch($id));
            } else {
                $payment->update(['status' => 'failed']);
            }

            return $success;
        }, 3);
    }

    public function cancel(Reservation $reservation, ?User $actor): void
    {
        $this->expire();
        DB::transaction(function () use ($reservation, $actor) {
            $reservation = Reservation::lockForUpdate()->findOrFail($reservation->id);
            if ($reservation->state === 'cancelled') {
                return;
            }
            $item = $reservation->items()->firstOrFail();
            if (
                ! in_array($reservation->state, [...Reservation::WAITING, 'paid'], true) ||
                $item->ends_at->lte(now()) ||
                (! $actor?->isManager() && $item->starts_at->lte(now()))
            ) {
                $this->reject('reservation', 'Отмена этой брони недоступна');
            }
            $this->release($reservation, 'cancelled');
        }, 3);
    }

    private function release(Reservation $reservation, string $state): void
    {
        $old = $reservation->state;
        $reservation->update(['state' => $state, 'expires_at' => null]);
        ServiceOrder::whereIn('booking_id', $reservation->items()->select('id'))
            ->whereNotIn('status', ['done', 'cancelled'])
            ->update(['status' => 'cancelled']);
        $reservation->items()->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        if ($payment = $reservation->payment) {
            $payment->update([
                'status' => $payment->status === 'paid' ? 'refunded' : 'cancelled',
                'completed_at' => now(),
            ]);
        }
        AuditLog::record(
            'Завершение бронирования',
            $reservation,
            Reservation::LABELS[$old],
            Reservation::LABELS[$state],
        );
    }
}
