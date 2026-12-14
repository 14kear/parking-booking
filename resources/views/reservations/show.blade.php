@extends('layouts.app')
@section('title', 'Карточка бронирования')
@section('content')
    @php($first = $reservation->items->first())
    @php($tz = config('parking.timezone'))
    @if (session('guest_code'))
        <div class="notice" role="status">
            <strong>Сохраните номер и код для повторного входа</strong>
            <p>Номер: {{ $reservation->number }}</p>
            <p>Код доступа: <b>{{ session('guest_code') }}</b>
            </p>
        </div>
    @endif
    <div class="card space-y-4">
        <div class="row">
            <h2>{{ $first->parkingSpace->parking->name }}</h2>
            <span class="badge">{{ $reservation->label() }}</span>
        </div>
        <p class="muted break-all">№ {{ $reservation->number }}</p>
        <p>{{ $first->starts_at->timezone($tz)->format('d.m.Y H:i') }} —
            {{ $first->ends_at->timezone($tz)->format('d.m.Y H:i') }} · {{ $tz }}</p>
        @if ($reservation->guest_name)
            <p>Гость: {{ $reservation->guest_name }} · {{ $reservation->guest_phone }}</p>
        @endif
        @foreach ($reservation->items as $item)
            <div class="line">
                <div>
                    <details>
                        <summary>Место {{ $item->parkingSpace->number }}</summary>
                        <p>Тариф {{ $item->hourly_rate }} ₽/ч ·
                            {{ $item->parkingSpace->is_accessible ? 'Специальное место' : 'Обычное место' }}</p>
                    </details>
                    <small>Уровень {{ $item->parkingSpace->floor }} ·
                        {{ $item->plate_snapshot ?: 'Для группы' }}</small>
                </div>
                <b>{{ $item->total_price }} ₽</b>
            </div>
            @foreach ($item->orders as $order)
                <div class="line">
                    <span>{{ $order->service->name }} ·
                        {{ $order->label() }} ·
                        {{ $order->prepaid ? 'Включено в платёж' : 'Оплата на месте' }}</span>
                    <span>{{ $order->price }}
                        ₽</span>
                    <small>Желаемое время {{ $order->desired_at->tz($tz)->format('d.m H:i') }}
                        @if ($order->planned_at && $order->status !== 'cancelled')
                            · По плану {{ $order->planned_at->tz($tz)->format('d.m H:i') }}
                        @endif
                    </small>
                </div>
            @endforeach
        @endforeach
        <p>Парковка {{ $reservation->base }} ₽ · скидка {{ $reservation->discount_percent }}%
            ({{ $reservation->discount_amount }} ₽)</p>
        <div class="row">
            <h2>Итого {{ $reservation->total }} ₽</h2>
            <span>{{ $reservation->payment ? \App\Models\Payment::LABELS[$reservation->payment->status] : 'Платёж не создан' }}</span>
        </div>
        @if ($reservation->expires_at)
            <p class="notice">Резерв до {{ $reservation->expires_at->timezone($tz)->format('d.m.Y H:i') }}</p>
        @endif
        @if ($reservation->state === 'payment')
            <form method="POST" action="{{ route('reservations.pay', $reservation->number) }}" class="row">
                @csrf
                <button class="btn" name="result" value="success">Оплатить</button>
                <button class="btn-secondary" name="result" value="fail">Имитировать отказ</button>
            </form>
        @endif
        @if ($reservation->state === 'review')
            <p>Документ автомобиля ожидает проверки сотрудником.</p>
        @endif
        @if ($reservation->state === 'confirmation')
            @can('review-accessibility')
                <form method="POST" action="{{ route('ops.decision', $reservation->number) }}" class="row">
                    @csrf
                    <button class="btn" name="decision" value="approve">Подтвердить заявку</button>
                    <button class="btn-danger" name="decision" value="reject">Отклонить</button>
                </form>
            @endcan
        @endif
        @if (in_array($reservation->state, ['expired', 'rejected', 'cancelled']))
            <a class="text-link" href="{{ route('map', $first->parkingSpace->parking_id) }}">Выбрать другое
                свободное место</a>
        @endif
        @if ($attempts->isNotEmpty())
            <h3>Попытки оплаты</h3>
            @foreach ($attempts as $attempt)
                <p>{{ \Carbon\Carbon::parse($attempt->created_at)->tz($tz)->format('d.m.Y H:i') }} ·
                    {{ $attempt->success ? 'Успешно' : 'Отклонено' }}</p>
            @endforeach
        @endif
    </div>
    @if ($reservation->state === 'paid' && $first->ends_at->isFuture())
        @foreach ($reservation->items as $item)
            @include('services.order-form')
        @endforeach
    @endif
    @if (in_array($reservation->state, [...\App\Models\Reservation::WAITING, 'paid']) && $first->ends_at->isFuture())
        @if ($first->starts_at->isFuture())
            <details class="card">
                <summary>Изменить бронирование</summary>
                <form class="space-y-4 mt-4" method="POST"
                    action="{{ route('reservations.revise', $reservation->number) }}"
                    onsubmit="return confirm('Переоформить бронь и отменить прежние услуги?')">
                    @csrf
                    @method('PATCH')
                    <p>Прежний платёж будет возвращён, услуги отменены. Стоимость новой заявки рассчитывается по
                        текущим тарифам.</p>
                    <input type="hidden" name="request_token" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <div class="form-grid">
                        @foreach (['starts_at' => 'Начало', 'ends_at' => 'Окончание'] as $key => $label)
                            <label>{{ $label }}
                                <input class="field" type="datetime-local" name="{{ $key }}"
                                    value="{{ $first->$key->timezone($tz)->format('Y-m-d\TH:i') }}" required>
                            </label>
                        @endforeach
                    </div>
                    <fieldset class="space-y-2">
                        <legend>Места и автомобили</legend>
                        @foreach ($parkingSpaces as $space)
                            @php($current = $reservation->items->firstWhere('parking_space_id', $space->id))
                            <div class="form-grid">
                                <label>
                                    <input type="checkbox" name="spaces[]" value="{{ $space->id }}"
                                        @checked($current)> Место
                                    {{ $space->number }}{{ $space->is_accessible ? ' · Специальное' : '' }}</label>
                                @if ($reservation->user_id)
                                    <label>Автомобиль для места {{ $space->number }}
                                        <select class="field" name="vehicles[{{ $space->id }}]">
                                            <option value="">Без автомобиля</option>
                                            @foreach ($vehicles as $vehicle)
                                                <option value="{{ $vehicle->id }}" @selected($current?->vehicle_id === $vehicle->id)>
                                                    {{ $vehicle->plate }} · {{ $vehicle->brand }}
                                                    {{ $vehicle->model }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                @endif
                            </div>
                        @endforeach
                    </fieldset>
                    <button class="btn">Переоформить</button>
                </form>
            </details>
        @endif
        @if ($first->starts_at->isFuture() || auth()->user()?->isManager())
            <form method="POST" action="{{ route('reservations.cancel', $reservation->number) }}"
                onsubmit="return confirm('Отменить все места и услуги этой брони?')">
                @csrf
                <button class="btn-danger">Отменить бронь</button>
            </form>
        @endif
    @endif
@endsection
