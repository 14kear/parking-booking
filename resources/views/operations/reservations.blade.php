@extends('layouts.app')
@section('title', request()->boolean('groups') ? 'Групповые бронирования' : 'Заявки на бронирование')
@section('content')
    <div class="card">
        @forelse($reservations as $reservation)
            <a class="line" href="{{ route('reservations.show', $reservation->number) }}">
                <div><b>{{ $reservation->items->first()->parkingSpace->parking->name }}</b><small>{{ $reservation->items->count() }}
                        мест · {{ $reservation->guest_name ?? 'Личный кабинет' }} ·
                        {{ $reservation->number }}</small></div><span
                    class="badge">{{ $reservation->label() }}</span>
        </a>@empty<p>Заявок пока нет.</p>
        @endforelse
    </div>{{ $reservations->links() }}
@endsection
