@extends('layouts.app')
@section('title', 'Обзор парковок')
@section('content')
    <div class="grid grid-cols-2 xl:grid-cols-3 gap-3">
        @foreach ($metrics as $label => $value)
            <div class="card">
                <p class="muted">{{ $label }}</p><strong
                    class="text-3xl tabular-nums">{{ $value }}</strong>
            </div>
        @endforeach
    </div>
    <div class="card">
        <h2>Заявки и проверки</h2>
        <div class="row mt-3"><a class="text-link" href="{{ route('ops.reservations') }}">Бронирования</a><a
                class="text-link" href="{{ route('vehicles.index', ['pending' => 1]) }}">Допуски автомобилей</a><a
                class="text-link" href="{{ route('residents') }}">Местные жители</a></div>
    </div>
@endsection
