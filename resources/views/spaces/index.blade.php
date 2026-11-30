@extends('layouts.app')
@section('title', 'Места — ' . $parking->name)
@section('content')
    <div class="flex flex-wrap gap-3">
        <a href="{{ route('parkings.index') }}" class="btn-secondary">К парковкам</a>
        @if ($parking->is_active)
            <a href="{{ route('bookings.create', ['parking' => $parking->id]) }}" class="btn">Подобрать свободное
                место</a>
        @endif
        @can('manage-parkings')
            <a href="{{ route('parkings.spaces.create', $parking) }}" class="btn-secondary">Добавить место</a>
        @endcan
    </div>
    <p class="text-slate-600">{{ $parking->address }}. Доступность на конкретное время проверяется при бронировании
    </p>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($spaces as $space)
            <article class="card space-y-3">
                <h2 class="text-xl font-semibold">Место {{ $space->number }}</h2>
                <p>{{ $space->floor === 0 ? 'Улица' : 'Уровень ' . $space->floor }} · {{ $space->hourly_rate }} ₽/час
                </p>
                @if ($space->is_accessible)
                    <p class="text-sm text-blue-800">Для людей с инвалидностью</p>
                @endif
                <p class="text-sm text-slate-600">
                    {{ $space->is_active && $parking->is_active ? 'Открыто для бронирования' : 'Закрыто для новых бронирований' }}
                </p>
                <div class="flex flex-wrap gap-2">
                    @can('manage-parkings')
                        <a class="btn-secondary" href="{{ route('blocks.index', $space) }}">Периоды закрытия</a><a
                            href="{{ route('parkings.spaces.edit', [$parking, $space]) }}"
                            class="btn-secondary">Изменить</a>
                    @endcan
                    @can('delete-parkings')
                        <form method="POST" action="{{ route('parkings.spaces.destroy', [$parking, $space]) }}"
                            onsubmit="return confirm('Удалить место?')">
                            @csrf @method('DELETE')<button class="btn-danger">Удалить</button>
                        </form>
                    @endcan
                </div>
            </article>
        @empty
            <p class="card sm:col-span-2">На этой парковке ещё нет мест</p>
        @endforelse
    </div>
    {{ $spaces->links() }}
@endsection
