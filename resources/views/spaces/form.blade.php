@extends('layouts.app')
@section('title', $space->exists ? 'Изменить место' : 'Добавить место')
@section('content')
    <form method="POST" action="{{ $space->exists ? route('parkings.spaces.update', [$parking, $space]) : route('parkings.spaces.store', $parking) }}" class="card max-w-2xl space-y-5">
        @csrf @if ($space->exists) @method('PUT') @endif
        <p class="text-slate-600">{{ $parking->name }} · {{ \App\Models\Parking::TYPES[$parking->type] }}</p>
        <div><label for="number" class="label">Номер места</label><input id="number" name="number" value="{{ old('number', $space->number) }}" maxlength="20" required class="field"></div>
        <div><label for="floor" class="label">Уровень</label><input id="floor" name="floor" type="number" value="{{ old('floor', $space->floor) }}" required class="field">
            <p class="mt-1 text-sm text-slate-600">Улица — 0, подземная парковка — отрицательные уровни, многоуровневая — от 1</p></div>
        <div><label for="hourly_rate" class="label">Цена за час, ₽</label><input id="hourly_rate" name="hourly_rate" type="number" min="0.01" max="100000" step="0.01" value="{{ old('hourly_rate', $space->hourly_rate) }}" required class="field"></div>
        <input type="hidden" name="is_accessible" value="0">
        <label class="flex min-h-11 items-center gap-3"><input type="checkbox" name="is_accessible" value="1" @checked(old('is_accessible', $space->is_accessible)) class="h-5 w-5 accent-blue-600">Место для людей с инвалидностью</label>
        <input type="hidden" name="is_active" value="0">
        <label class="flex min-h-11 items-center gap-3"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $space->is_active)) class="h-5 w-5 accent-blue-600">Открыто для новых бронирований</label>
        <p class="text-sm text-slate-600">Закрытие места не отменяет существующие брони</p>
        <div class="flex gap-3"><button class="btn">Сохранить</button><a href="{{ route('parkings.spaces.index', $parking) }}" class="btn-secondary">Назад</a></div>
    </form>
@endsection
