@extends('layouts.app')
@section('title', 'Бронь №' . $booking->id)
@section('content')
    <article class="card max-w-3xl space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold">{{ $booking->parkingSpace->parking->name }}</h2>
            <span class="badge">{{ $booking->statusLabel() }}</span>
        </div>
        <p class="text-slate-600">{{ $booking->parkingSpace->parking->address }}</p>
        @if ($booking->reservation)
            <a class="text-link" href="{{ route('reservations.show', $booking->reservation->number) }}">Открыть заявку
                и оплату</a>
        @endif
        <dl class="grid gap-5 sm:grid-cols-2">
            <div>
                <dt class="text-sm text-slate-600">Место</dt>
                <dd class="mt-1 font-medium">{{ $booking->parkingSpace->number }} ·
                    {{ $booking->parkingSpace->floor === 0 ? 'улица' : 'уровень ' . $booking->parkingSpace->floor }}
                </dd>
            </div>
            <div>
                <dt class="text-sm text-slate-600">Автомобиль</dt>
                <dd class="mt-1 font-medium">{{ $booking->plate_snapshot }}</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-600">Начало</dt>
                <dd class="mt-1 font-medium">
                    {{ $booking->starts_at->setTimezone(config('parking.timezone'))->format('d.m.Y H:i') }}</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-600">Окончание</dt>
                <dd class="mt-1 font-medium">
                    {{ $booking->ends_at->setTimezone(config('parking.timezone'))->format('d.m.Y H:i') }}</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-600">Тариф при бронировании</dt>
                <dd class="mt-1 font-medium">{{ $booking->hourly_rate }} ₽/час</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-600">Стоимость</dt>
                <dd class="mt-1 text-xl font-semibold">{{ $booking->total_price }} ₽</dd>
            </div>
        </dl>
        @if ($booking->parkingSpace->is_accessible)
            <p class="text-blue-800">Место для людей с инвалидностью</p>
        @endif
        <p class="text-sm text-slate-600">Время: {{ config('parking.timezone') }}. Расчёт стоимости поминутный.
            Расчёт ведётся в рублях</p>
        @if (auth()->user()->isManager())
            <p class="text-sm text-slate-600">Клиент:
                {{ $booking->user?->name ?? $booking->reservation?->guest_name }} · {{ $booking->user?->email }}
            </p>
        @endif
        <div class="flex flex-wrap gap-3 border-t border-slate-200 pt-5">
            <a href="{{ route('bookings.index') }}" class="btn-secondary">К списку</a>
            @if ($booking->status === 'confirmed' && $booking->starts_at->isFuture())
                <a href="{{ route('bookings.edit', $booking) }}" class="btn">Изменить</a>
            @endif
            @if (
                $booking->status === 'confirmed' &&
                    $booking->ends_at->isFuture() &&
                    ($booking->starts_at->isFuture() || auth()->user()->isManager()))
                <form method="POST" action="{{ route('bookings.cancel', $booking) }}"
                    onsubmit="return confirm('Отменить бронь?')">
                    @csrf
                    @method('PATCH')
                    <button class="btn-danger">Отменить бронь</button>
                </form>
            @endif
            @can('manage-parkings')
                @if ($booking->status === 'cancelled' && !$booking->reservation_id && !$booking->orders()->exists())
                    <form method="POST" action="{{ route('bookings.destroy', $booking) }}"
                        onsubmit="return confirm('Удалить запись из истории?')">
                        @csrf
                        @method('DELETE')
                        <button class="btn-danger">Удалить запись</button>
                    </form>
                @endif
            @endcan
        </div>
        @if ($booking->status === 'confirmed')
            <p class="text-sm text-slate-600">Изменение и самостоятельная отмена доступны до начала брони. После
                начала обратитесь к менеджеру</p>
        @endif
        @if (!$booking->reservation_id && $booking->status === 'confirmed')
            @include('services.order-form', ['item' => $booking])
        @endif
    </article>
@endsection
