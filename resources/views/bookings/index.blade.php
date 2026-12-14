@extends('layouts.app')
@section('title', auth()->user()->isManager() ? 'Все брони' : 'Мои брони')
@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div>
                <label for="status" class="label">Показать</label>
                <select id="status" name="status" class="field">
                    <option value="">Все брони</option>
                    @foreach (['upcoming' => 'Будущие', 'current' => 'Текущие', 'completed' => 'Завершённые', 'cancelled' => 'Отменённые'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn-secondary">Показать</button>
        </form>
        <a href="{{ route('parkings.index') }}" class="btn">Новая бронь</a>
    </div>
    <div class="space-y-4">
        @forelse ($bookings as $booking)
            <article class="card flex flex-wrap items-center justify-between gap-4">
                <div class="space-y-2">
                    <h2 class="text-lg font-semibold">{{ $booking->parkingSpace->parking->name }} · место
                        {{ $booking->parkingSpace->number }}</h2>
                    <p>{{ $booking->starts_at->setTimezone(config('parking.timezone'))->format('d.m.Y H:i') }} —
                        {{ $booking->ends_at->setTimezone(config('parking.timezone'))->format('d.m.Y H:i') }}</p>
                    <p class="text-sm text-slate-600">{{ $booking->plate_snapshot }} · {{ $booking->total_price }} ₽
                        за место
                        @if ($booking->reservation?->discount_percent)
                            до скидки {{ $booking->reservation->discount_percent }}%
                        @endif
                        · {{ $booking->statusLabel() }}
                    </p>
                    @if (auth()->user()->isManager())
                        <p class="text-sm text-slate-600">Клиент:
                            {{ $booking->user?->name ?? $booking->reservation?->guest_name }} ·
                            {{ $booking->user?->email }}</p>
                    @endif
                </div>
                <a href="{{ $booking->reservation_id ? route('reservations.show', $booking->reservation->number) : route('bookings.show', $booking) }}"
                    class="btn-secondary">Открыть бронь №{{ $booking->id }}</a>
            </article>
        @empty
            <p class="card">Броней пока нет</p>
        @endforelse
    </div>
    <p class="text-sm text-slate-600">Часовой пояс: {{ config('parking.timezone') }}</p>
    {{ $bookings->links() }}
@endsection
