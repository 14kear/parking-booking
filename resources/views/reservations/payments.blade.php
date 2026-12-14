@extends('layouts.app')
@section('title', 'История платежей')
@section('content')
    <div class="card">
        @forelse($payments as $payment)
            <a class="line" href="{{ route('reservations.show', $payment->reservation->number) }}">
                <div>
                    <b>Платёж
                        №{{ $payment->id }}</b>
                    <small>{{ $payment->created_at->tz(config('parking.timezone'))->format('d.m.Y H:i') }}
                        ·
                        {{ \App\Models\Payment::LABELS[$payment->status] }}</small>
                    <small>{{ $payment->reservation->user?->name ?? $payment->reservation->guest_name }}
                        · Бронь {{ $payment->reservation->number }}</small>
                    @if ($payment->completed_at)
                        <small>Завершение:
                            {{ $payment->completed_at->tz(config('parking.timezone'))->format('d.m.Y H:i') }}</small>
                    @endif
                </div>
                <strong>{{ $payment->amount }} ₽</strong>
            </a>
        @empty
            <p>Платежей пока нет.</p>
        @endforelse
    </div>
    {{ $payments->links() }}
@endsection
