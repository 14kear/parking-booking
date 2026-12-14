@extends('layouts.app')
@section('title', auth()->user()->role === 'employee' ? 'Мои задания' : 'Автомобильные услуги')
@section('content')
    @if (in_array(auth()->user()->role, ['client', 'admin'], true))
        <div class="grid gap-3 md:grid-cols-2">
            @foreach ($services as $service)
                <div class="card">
                    <h2>{{ $service->name }}</h2>
                    <p>{{ $service->price }} ₽ · {{ $service->duration_minutes }} мин ·
                        {{ $service->active ? 'Доступна' : 'Отключена' }}</p>
                    @can('manage-users')
                        <details>
                            <summary>Изменить услугу</summary>
                            @include('services.catalog', ['entry' => $service])
                        </details>
                    @endcan
                </div>
            @endforeach
        </div>
        @can('manage-users')
            <details class="card">
                <summary>Добавить услугу</summary>
                @include('services.catalog', ['entry' => null])
            </details>
        @else
            <div class="row">
                <p>Добавить услугу можно при выборе места или в карточке брони.</p>
                <a href="{{ route('bookings.index') }}" class="btn-secondary">К моим броням</a>
            </div>
        @endcan
    @endif
    @if ($orders)
        @if (auth()->user()->isManager())
            <div class="row">
                <h2>{{ $waiting ? 'Без исполнителя' : 'Заказы' }}</h2>
                <a class="btn-secondary"
                    href="{{ route('services.index', $waiting ? [] : ['waiting' => 1]) }}">{{ $waiting ? 'Показать все' : 'Без исполнителя' }}</a>
            </div>
        @endif
        @forelse ($orders as $order)
            <livewire:service-order-card :order="$order" :employees="$employees" :key="$order->id" />
        @empty
            <div class="card">
                {{ auth()->user()->role === 'employee' ? 'Вам пока не назначили заданий.' : 'Заказов пока нет.' }}
            </div>
        @endforelse
        {{ $orders->links() }}
    @endif
@endsection
