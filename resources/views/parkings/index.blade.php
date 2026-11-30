@extends('layouts.app')
@section('title', 'Парковки')
@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div><label for="type" class="label">Тип парковки</label>
                <select id="type" name="type" class="field">
                    <option value="">Все типы</option>
                    @foreach (\App\Models\Parking::TYPES as $value => $label)
                        <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn-secondary">Показать</button>
        </form>
        @can('manage-parkings')
            <a href="{{ route('parkings.create') }}" class="btn">Добавить парковку</a>
        @endcan
    </div>
    <div class="grid gap-5 md:grid-cols-2">
        @forelse ($parkings as $parking)
            <article class="card flex flex-col gap-4">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <h2 class="text-xl font-semibold">{{ $parking->name }}</h2>
                    <span class="badge">{{ \App\Models\Parking::TYPES[$parking->type] }}</span>
                </div>
                <p class="text-slate-600">{{ $parking->address }}</p>
                <p>{{ $parking->spaces_count }} мест · из них {{ $parking->accessible_spaces_count }} для людей с
                    инвалидностью</p>
                <p class="text-sm {{ $parking->is_active ? 'text-green-800' : 'text-red-800' }}">
                    {{ $parking->is_active ? 'Открыта для бронирования' : 'Закрыта для новых бронирований' }}</p>
                <div class="mt-auto flex flex-wrap gap-3">
                    @if ($parking->is_active)
                        <a href="{{ route('map', $parking) }}" class="btn">Выбрать на карте</a>
                    @endif
                    @auth <a href="{{ route('parkings.spaces.index', $parking) }}" class="btn-secondary">Места</a>
                    @endauth
                    @can('manage-parkings')
                        <a href="{{ route('parkings.edit', $parking) }}" class="btn-secondary">Изменить</a>
                    @endcan
                    @can('delete-parkings')
                        <form method="POST" action="{{ route('parkings.destroy', $parking) }}"
                            onsubmit="return confirm('Удалить парковку?')">
                            @csrf @method('DELETE')<button class="btn-danger">Удалить</button>
                        </form>
                    @endcan
                </div>
            </article>
        @empty
            <p class="card md:col-span-2">Парковок пока нет</p>
        @endforelse
    </div>
    {{ $parkings->links() }}
@endsection
