@extends('layouts.app')
@section('title', $manager ? 'Расписание сотрудников' : 'Мои смены')
@section('content')
    @if ($manager)
        <div class="grid gap-3 md:grid-cols-2">
            <details class="card">
                <summary>Добавить смену</summary>
                @if ($employees->isEmpty())
                    <p class="muted mt-3">Попросите администратора создать учётную запись сотрудника услуг.</p>
                @else
                    @include('services.shift-form', ['shift' => null])
                @endif
            </details>
            <details class="card">
                <summary>Настройки распределения</summary>
                <form method="POST" action="{{ route('shifts.settings') }}" class="mt-4 space-y-3">
                    @csrf
                    @method('PUT')
                    <label>Максимальное ожидание, мин
                        <input class="field" type="number" required name="max_wait_minutes" min="0"
                            max="240" value="{{ $wait }}">
                    </label>
                    <p class="muted">Если свободных сотрудников нет, назначим ближайшего в пределах этого времени.
                        При нуле задание получит только тот, кто свободен к выбранному времени.</p>
                    <h3>Длительность новых заказов, мин</h3>
                    @foreach ($services as $service)
                        <label>{{ $service->name }}
                            <input class="field" type="number" min="1" max="480" required
                                name="duration[{{ $service->id }}]" value="{{ $service->duration_minutes }}">
                        </label>
                    @endforeach
                    <button class="btn">Сохранить</button>
                </form>
            </details>
        </div>
    @endif
    <div class="row">
        <div>
            <h2>{{ $week->format('d.m') }} — {{ $week->addDays(6)->format('d.m.Y') }}</h2>
            <p class="muted">Часовой пояс · {{ $tz }}</p>
        </div>
        <nav class="flex flex-wrap gap-2" aria-label="Недели">
            <a class="btn-secondary"
                href="{{ route('shifts.index', ['week' => $week->subWeek()->toDateString()]) }}">← Назад</a>
            <a class="btn-secondary" href="{{ route('shifts.index') }}">Сегодня</a>
            <a class="btn-secondary"
                href="{{ route('shifts.index', ['week' => $week->addWeek()->toDateString()]) }}">Вперёд →</a>
        </nav>
    </div>
    @foreach ($employees as $employee)
        @php
            $roster = $shifts->get($employee->id, collect());
            $current = $onDuty->get($employee->id);
            $tasks = $orders->get($employee->id, collect());
            $working = $tasks->firstWhere('status', 'working');
        @endphp
        <section class="card space-y-4">
            <div class="row">
                <h2>{{ $employee->name }}</h2>
                <span
                    class="badge">{{ $current ? 'На смене до ' . $current->ends_at->tz($tz)->format('H:i') : 'Вне смены' }}</span>
            </div>
            <p class="muted">
                Активных заданий · {{ $tasks->count() }} · {{ $tasks->sum('duration_minutes') }} мин по плану
                @if ($working)
                    · В работе №{{ $working->id }} ·
                    {{ $working->expectedEnd()->isFuture() ? 'до ' . $working->expectedEnd()->tz($tz)->format('H:i') : 'дольше плана' }}
                @endif
            </p>
            <div class="grid gap-2 md:grid-cols-7">
                @foreach (['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'] as $index => $name)
                    @php
                        $day = $week->addDays($index);
                        $daily = $roster->filter(
                            fn($item) => $item->starts_at->lt($day->addDay()) && $item->ends_at->gt($day),
                        );
                    @endphp
                    <div @class([
                        'rounded-lg p-2 text-sm flex justify-between md:block',
                        'bg-slate-50' => $daily->isEmpty(),
                        'bg-teal-50 text-teal-950' => $daily->isNotEmpty(),
                        'ring-2 ring-teal-600' => $day->isToday(),
                    ])>
                        <strong>{{ $name }} {{ $day->format('d') }}</strong>
                        <div>
                            @forelse ($daily as $item)
                                <p>{{ $item->starts_at->tz($tz)->max($day)->format('H:i') }}–<wbr>{{ $item->ends_at->gte($day->addDay()) ? '24:00' : $item->ends_at->tz($tz)->format('H:i') }}
                                </p>
                            @empty
                                <span class="muted">Выходной</span>
                            @endforelse
                        </div>
                    </div>
                @endforeach
            </div>
            @if ($manager && $roster->isNotEmpty())
                <details>
                    <summary>Изменить смены</summary>
                    @foreach ($roster as $shift)
                        @include('services.shift-form')
                    @endforeach
                </details>
            @endif
        </section>
    @endforeach
@endsection
