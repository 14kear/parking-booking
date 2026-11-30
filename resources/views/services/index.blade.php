@extends('layouts.app')
@section('title', auth()->user()->role === 'employee' ? 'Мои задания' : 'Автомобильные услуги')
@section('content')
    @if (auth()->user()->role !== 'employee')
        <div class="grid gap-3 md:grid-cols-2">
            @foreach ($services as $service)
                <div class="card">
                    <h2>{{ $service->name }}</h2>
                    <p>{{ $service->price }} ₽ · {{ $service->active ? 'Доступна' : 'Отключена' }}</p>
                    @can('manage-parkings')
                        <details>
                            <summary>Изменить услугу</summary>@include('services.catalog', ['entry' => $service])
                        </details>
                    @endcan
                </div>
            @endforeach
        </div>
        @can('manage-parkings')
            <details class="card">
                <summary>Добавить услугу</summary>@include('services.catalog', ['entry' => null])
        </details>@else<p>Услугу можно добавить при выборе места или в карточке своей брони.</p>
        @endcan
    @endif
    <h2>Заказы</h2>
    @forelse($orders as $order)
        <article class="card space-y-3">
            <div class="row">
                <h3>№{{ $order->id }} · {{ $order->service->name }}</h3><span
                    class="badge">{{ \App\Models\ServiceOrder::LABELS[$order->status] }}</span>
            </div>
            <p>{{ $order->booking->parkingSpace->parking->name }} · место
                {{ $order->booking->parkingSpace->number }} ·
                {{ $order->desired_at->tz(config('parking.timezone'))->format('d.m.Y H:i') }}</p>
            <p>Клиент: {{ $order->booking->user?->name ?? $order->booking->reservation?->guest_name }} ·
                {{ $order->booking->plate_snapshot ?? 'Гостевой автомобиль' }}
                {{ $order->booking->vehicle?->brand }} {{ $order->booking->vehicle?->model }}</p>
            <p>{{ $order->comment }} {{ $order->employee_comment }}</p>
            <p>Исполнитель: {{ $order->employee?->name ?? 'Ожидает назначения' }}</p>
            @if (
                (auth()->user()->isStaff() || auth()->user()->role === 'employee') &&
                    !in_array($order->status, ['done', 'cancelled']) &&
                    $order->booking->status === 'confirmed')
                <form method="POST" action="{{ route('services.change', $order) }}" class="form-grid">@csrf
                    @method('PATCH')
                    @can('manage-parkings')
                        @if (in_array($order->status, ['waiting', 'assigned']))
                            <label>Исполнитель<select class="field" name="employee_id">
                                    <option value="">Выберите сотрудника</option>
                                    @foreach ($employees as $employee)
                                        <option value="{{ $employee->id }}" @selected($employee->id === $order->employee_id)>
                                            {{ $employee->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                    @endcan
                    <label>Комментарий<input class="field" name="comment" maxlength="500"></label>
                    <div class="flex flex-wrap items-end gap-2">
                        @can('manage-parkings')
                            @if (in_array($order->status, ['waiting', 'assigned']))
                                <button class="btn" name="status" value="assigned">Назначить</button>
                            @endif
                        @endcan
                        @foreach (['assigned' => ['accepted', 'Принять заявку'], 'accepted' => ['working', 'Начать выполнение'], 'working' => ['done', 'Завершить']] as $from => $action)
                            @if ($order->status === $from)
                                <button class="btn" name="status"
                                    value="{{ $action[0] }}">{{ $action[1] }}</button>
                            @endif
                        @endforeach
                        @if (!$order->prepaid)
                            <button class="btn-danger" name="status" value="cancelled"
                                onclick="return confirm('Отменить услугу?')">Отменить</button>
                        @endif
                    </div>
                </form>
            @endif
    </article>@empty<div class="card">Заказов пока нет.</div>
    @endforelse {{ $orders->links() }}
@endsection
