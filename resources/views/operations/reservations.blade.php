@extends('layouts.app')
@section('title', request()->boolean('groups') ? 'Групповые бронирования' : 'Заявки на бронирование')
@section('content')
    <nav class="flex flex-wrap gap-2">
        <a class="{{ request()->anyFilled(['groups', 'state']) ? 'btn-secondary' : 'btn' }}"
            href="{{ route('ops.reservations') }}">Все заявки</a>
        <a class="{{ request()->boolean('groups') ? 'btn' : 'btn-secondary' }}"
            href="{{ route('ops.reservations', ['groups' => 1]) }}">Групповые</a>
        @foreach (['confirmation' => 'На подтверждение', 'payment' => 'Ждут оплаты'] as $state => $title)
            <a class="{{ request('state') === $state ? 'btn' : 'btn-secondary' }}"
                href="{{ route('ops.reservations', ['state' => $state]) }}">{{ $title }}</a>
        @endforeach
    </nav>
    <div class="card">
        @forelse($reservations as $reservation)
            <a class="line" href="{{ route('reservations.show', $reservation->number) }}">
                <div>
                    <b>{{ $reservation->items->first()->parkingSpace->parking->name }}</b>
                    <small>{{ $reservation->items->count() }}
                        мест · {{ $reservation->guest_name ?? $reservation->user?->name }} ·
                        {{ $reservation->items->first()->starts_at->tz(config('parking.timezone'))->format('d.m.Y H:i') }}
                        · №{{ $reservation->id }}</small>
                </div>
                <span class="badge">{{ $reservation->label() }}</span>
            </a>
        @empty
            <p>Заявок пока нет.</p>
        @endforelse
    </div>
    {{ $reservations->links() }}
@endsection
