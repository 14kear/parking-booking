@extends('layouts.app')
@section('title', $title)
@section('content')
    @if ($role === 'employee')
        @php($tz = config('parking.timezone'))
        <section class="card space-y-4">
            <div class="row">
                <strong>
                    @if (!$shift)
                        Смен пока нет
                    @elseif ($shift->starts_at->isFuture())
                        Ближайшая смена · {{ $shift->starts_at->tz($tz)->format('d.m H:i') }}
                    @else
                        На смене до {{ $shift->ends_at->tz($tz)->format('H:i') }}
                    @endif
                </strong>
                <a class="text-link" href="{{ route('shifts.index') }}">Мои смены</a>
            </div>
            @if ($task)
                <div class="row">
                    <div>
                        <h2>{{ $task->service->name }} · {{ $task->planned_at?->tz($tz)->format('d.m H:i') }}</h2>
                        <p>{{ $task->booking->parkingSpace->parking->name }} · Место
                            {{ $task->booking->parkingSpace->number }}</p>
                    </div>
                    <a class="btn" href="{{ route('services.index') }}">Открыть задания</a>
                </div>
            @else
                <p class="muted">Активных заданий пока нет.</p>
            @endif
        </section>
    @endif
    @if ($role === 'manager' && $workload['Без исполнителя'])
        <div class="row rounded-xl border border-amber-200 bg-amber-50 p-4">
            <strong>Заказы без исполнителя · {{ $workload['Без исполнителя'] }}</strong>
            <a href="{{ route('services.index', ['waiting' => 1]) }}" class="btn-secondary">Назначить сотрудника</a>
        </div>
    @endif
    <div class="row">
        <nav aria-label="Период графиков" class="dash-period">
            @foreach ($period::LABELS as $key => $label)
                <a href="{{ route('dashboard', ['period' => $key]) }}"
                    @if ($period->name === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <p class="muted">
            {{ $period->start->timezone(config('parking.timezone'))->format('d.m.Y H:i') }}
            — {{ $period->end->timezone(config('parking.timezone'))->format('d.m.Y H:i') }}
        </p>
    </div>

    @if (isset($metrics))
        <dl class="card dash-stats">
            @foreach ($metrics as $label => $value)
                <div>
                    <dt>{{ $label }}</dt>
                    <dd>{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    @if ($role === 'admin')
        <section class="card">
            <div class="row">
                <h2>Новые аккаунты · {{ array_sum($registrations) }}</h2>
                <a class="text-link" href="{{ route('users.index') }}">Пользователи</a>
            </div>
            @include('operations.chart', ['series' => ['Создано' => $registrations]])
        </section>
        <a class="btn-secondary" href="{{ route('services.index') }}">Справочник услуг</a>
    @endif

    @if ($role === 'manager')
        <div class="grid gap-4 xl:grid-cols-2">
            <section class="card">
                <div class="row">
                    <h2>Загрузка мест</h2>
                    <a class="text-link" href="{{ route('ops.spaces') }}">Все места</a>
                </div>
                <p class="muted mt-1">Парковок · {{ $parkings }} &nbsp; Всего мест ·
                    {{ array_sum(array_slice($metrics, 0, 3)) }}</p>
                @include('operations.chart', ['series' => $occupancy])
                <div class="dash-key">
                    @foreach ($occupancy as $name => $values)
                        <span><i class="dash-color-{{ $loop->index }}"></i>{{ $name }}</span>
                    @endforeach
                </div>
                <p class="muted mt-2">На конец каждого интервала с учётом резервов, закрытий и текущего состава
                    парковок.</p>
            </section>
            <section class="card">
                <div class="row">
                    <h2>Новые брони · {{ array_sum($bookings) }}</h2>
                    <a class="text-link" href="{{ route('bookings.index') }}">Брони</a>
                </div>
                <p class="muted mt-1">Каждая заявка учитывается один раз, включая отменённые.</p>
                @include('operations.chart', ['series' => ['Создано' => $bookings]])
                <div class="row mt-4">
                    <a class="text-link" href="{{ route('payments') }}">Оплаты за период</a>
                    <strong>{{ $revenue }} ₽</strong>
                </div>
                <p class="muted mt-1">Без возвращённых платежей</p>
            </section>
        </div>
    @endif

    @if ($role !== 'admin')
        <div class="grid gap-4 xl:grid-cols-2">
            <section class="card">
                <div class="row">
                    <h2>{{ $role === 'employee' ? 'Мои задания' : 'Заказы услуг' }}</h2>
                    <a class="text-link" href="{{ route('services.index') }}">К заданиям</a>
                </div>
                <p class="muted mt-2">Сейчас</p>
                <dl class="dash-stats dash-work">
                    @foreach ($workload as $label => $value)
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($role === 'manager')
                    <a class="text-link" href="{{ route('shifts.index') }}">Расписание смен</a>
                @endif
            </section>
            <section class="card">
                <h2>Выполнено услуг · {{ array_sum($done) }}</h2>
                @include('operations.chart', ['series' => ['Выполнено' => $done]])
            </section>
        </div>
    @endif

    @if ($role === 'manager')
        <section class="card">
            <h2>На контроле</h2>
            <div class="row mt-4">
                <a class="text-link"
                    href="{{ route('ops.reservations', ['state' => 'confirmation']) }}">Подтверждение брони ·
                    {{ $awaitingConfirmation }}</a>
                <a class="text-link" href="{{ route('vehicles.index', ['pending' => 1]) }}">Допуски ·
                    {{ $vehicles }}</a>
                <a class="text-link" href="{{ route('residents') }}">Местные жители · {{ $residents }}</a>
                <a class="text-link" href="{{ route('ops.reservations', ['state' => 'payment']) }}">Ждут оплаты ·
                    {{ $awaitingPayment }}</a>
            </div>
        </section>
    @endif
@endsection
