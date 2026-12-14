@extends('layouts.app')
@section('title', 'Парковки')
@section('content')
    <div class="row">
        <form method="GET" class="lot-search">
            <label>Название или адрес
                <input class="field" name="q" type="search" value="{{ request()->string('q') }}" maxlength="120"
                    placeholder="Поиск парковки">
            </label>
            <label>Тип парковки
                <select name="type" class="field">
                    <option value="">Все типы</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}
                        </option>
                    @endforeach
                </select>
            </label>
            <button class="btn-secondary">Найти</button>
            @if (request()->anyFilled(['q', 'type']))
                <a href="{{ route('parkings.index') }}" class="text-link">Сбросить</a>
            @endif
        </form>
        @can('manage-parkings')
            <a href="{{ route('parkings.create') }}" class="btn">Добавить парковку</a>
        @endcan
    </div>
    <div @class([
        'grid gap-5 md:grid-cols-2',
        'xl:grid-cols-3' => auth()->guest(),
    ])>
        @forelse ($parkings as $parking)
            <article class="card lot">
                <div class="lot-heading">
                    <span class="lot-sign">
                        @include('partials.parking-icon', ['type' => $parking->type])
                    </span>
                    <div>
                        <span class="muted">{{ $types[$parking->type] }}</span>
                        <h2>{{ $parking->name }}</h2>
                    </div>
                </div>
                <p>{{ $parking->address }}</p>
                <div class="lot-info">
                    @if ($parking->is_active && $parking->spaces_count)
                        <div class="row">
                            <span class="lot-availability" data-free="{{ (int) ($parking->free_count > 0) }}">
                                Свободно сейчас {{ $parking->free_count }} из {{ $parking->spaces_count }}
                            </span>
                            @if ($parking->spaces_min_hourly_rate)
                                <strong>от {{ $parking->spaces_min_hourly_rate }} ₽/ч</strong>
                            @endif
                        </div>
                    @elseif ($parking->is_active)
                        <p class="muted">Мест пока нет</p>
                    @else
                        <p class="muted">Парковка закрыта для новых бронирований</p>
                    @endif
                    @if ($parking->accessible_spaces_count)
                        <small class="muted">Специальных мест · {{ $parking->accessible_spaces_count }}
                            @guest · по допуску после входа @endguest
                        </small>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($parking->is_active && $parking->spaces_count)
                        <a href="{{ route('map', $parking) }}" class="btn">
                            {{ auth()->user()?->cannot('use-booking') ? 'Карта мест' : 'Выбрать на карте' }}
                        </a>
                    @endif
                    @auth
                        <a href="{{ route('parkings.spaces.index', $parking) }}" class="btn-secondary">Места</a>
                    @endauth
                    @can('manage-parkings')
                        <a href="{{ route('parkings.edit', $parking) }}" class="btn-secondary">Изменить</a>
                        <form method="POST" action="{{ route('parkings.destroy', $parking) }}"
                            onsubmit="return confirm('Удалить парковку?')">
                            @csrf
                            @method('DELETE')
                            <button class="btn-danger">Удалить</button>
                        </form>
                    @endcan
                </div>
            </article>
        @empty
            <p class="card md:col-span-2">
                {{ request()->anyFilled(['q', 'type']) ? 'По этим условиям ничего не нашли. Измените адрес или тип парковки.' : 'Парковок пока нет.' }}
            </p>
        @endforelse
    </div>
    {{ $parkings->links() }}
@endsection
