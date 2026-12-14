@extends('layouts.app')
@section('title', $vehicle->exists ? 'Изменить автомобиль' : 'Добавить автомобиль')
@section('content')
    <form enctype="multipart/form-data" method="POST"
        action="{{ $vehicle->exists ? route('vehicles.update', $vehicle) : route('vehicles.store') }}"
        class="card max-w-2xl space-y-5">
        @csrf
        @if ($vehicle->exists)
            @method('PUT')
        @endif
        <div>
            <label for="plate" class="label">Госномер</label>
            <input id="plate" name="plate" value="{{ old('plate', $vehicle->plate) }}" maxlength="20" required
                class="field">
            <p class="mt-1 text-sm text-slate-600">Буквы и цифры. Пробелы и дефисы уберём автоматически</p>
        </div>
        <div>
            <label for="brand" class="label">Марка</label>
            <input id="brand" name="brand" value="{{ old('brand', $vehicle->brand) }}" maxlength="80" required
                class="field">
        </div>
        <div>
            <label for="model" class="label">Модель</label>
            <input id="model" name="model" value="{{ old('model', $vehicle->model) }}" maxlength="80" required
                class="field">
        </div>
        <input type="hidden" name="accessibility_requested" value="0">
        <label class="flex min-h-11 items-start gap-3">
            <input type="checkbox" name="accessibility_requested" value="1" @checked(old('accessibility_requested', in_array($vehicle->accessibility_status, ['pending', 'approved'], true)))
                class="mt-1 h-5 w-5 shrink-0 accent-blue-600">Нужен
            допуск к местам для людей с инвалидностью</label>
        <label class="label">Подтверждающее изображение (JPEG, PNG, WebP, до 4 МБ)
            <input class="field" type="file" name="proof" accept="image/jpeg,image/png,image/webp">
        </label>
        <p class="text-sm text-slate-600">Заявку проверяет менеджер. До подтверждения доступны обычные места</p>
        <div class="flex gap-3">
            <button class="btn">Сохранить</button>
            <a href="{{ route('vehicles.index') }}" class="btn-secondary">Назад</a>
        </div>
    </form>
@endsection
