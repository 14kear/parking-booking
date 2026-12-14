<article class="card space-y-3">
    <div class="row">
        <h3>№{{ $order->id }} · {{ $order->service->name }}</h3>
        <span class="badge" role="status">{{ $order->label() }}</span>
    </div>
    <p>{{ $order->booking->parkingSpace->parking->name }} · место {{ $order->booking->parkingSpace->number }} ·
        {{ $order->desired_at->tz(config('parking.timezone'))->format('d.m.Y H:i') }}</p>
    <p class="muted">{{ $order->price }} ₽ · {{ $order->duration_minutes }} мин
        @if ($order->finished_at)
            · Завершено {{ $order->finished_at->tz(config('parking.timezone'))->format('d.m H:i') }}
        @elseif ($order->planned_at && $order->status !== 'cancelled')
            · {{ $order->started_at ? 'Начало' : 'По плану' }}
            {{ ($order->started_at ?? $order->planned_at)->tz(config('parking.timezone'))->format('d.m H:i') }}–{{ $order->expectedEnd()->tz(config('parking.timezone'))->format('H:i') }}
        @endif
    </p>
    <p>Клиент: {{ $order->booking->user?->name ?? $order->booking->reservation?->guest_name }} ·
        {{ $order->booking->plate_snapshot ?? 'Гостевой автомобиль' }}
        {{ $order->booking->vehicle?->brand }} {{ $order->booking->vehicle?->model }}</p>
    @if ($order->comment)
        <p>{{ $order->comment }}</p>
    @endif
    @if ($order->employee_comment)
        <p>{{ $order->employee_comment }}</p>
    @endif
    @if ($order->employee)
        <p>Исполнитель: {{ $order->employee->name }}</p>
    @endif

    @if ($order->expired() && $order->prepaid)
        <p class="notice">Предоплаченная услуга не выполнена. Менеджеру нужно согласовать возврат с клиентом.</p>
    @endif
    @if (
        $order->booking->status === 'confirmed' &&
            !$order->expired() &&
            !in_array($order->status, ['done', 'cancelled'], true))
        @if (($staff || $executor) && $order->expectedEnd()->isPast())
            <p class="notice">Плановое время истекло. Проверьте статус задания.</p>
        @endif
        @if ($staff && in_array($order->status, ['waiting', 'assigned', 'accepted'], true))
            @if ($order->status === 'assigned')
                <p class="muted">Ожидает принятия сотрудником</p>
            @endif
            <details wire:key="assignment-{{ $order->id }}-{{ $order->employee_id ?? 'waiting' }}"
                @if (!$order->employee_id) open @endif>
                <summary>{{ $order->employee_id ? 'Сменить исполнителя' : 'Выбрать исполнителя' }}</summary>
                <a class="text-link"
                    href="{{ route('shifts.index', ['week' => $order->desired_at->tz(config('parking.timezone'))->toDateString()]) }}">Проверить
                    смены</a>
                <form wire:submit="change('assigned')" class="mt-3 flex flex-wrap items-end gap-3">
                    <label>Исполнитель
                        <select class="field" wire:model="employeeId" required>
                            <option value="">Выберите сотрудника</option>
                            @foreach ($employees as $id => $name)
                                @if ($id != $order->employee_id)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endif
                            @endforeach
                        </select>
                    </label>
                    <button class="btn"
                        type="submit">{{ $order->employee_id ? 'Сохранить назначение' : 'Назначить' }}</button>
                </form>
            </details>
        @endif

        @if ($executor && $nextStep)
            <form wire:submit="change('{{ $nextStep['status'] }}')" class="flex flex-wrap items-end gap-3">
                <label>Комментарий
                    <input class="field" wire:model="comment" maxlength="500">
                </label>
                <button class="btn" type="submit">{{ $nextStep['label'] }}</button>
            </form>
        @endif

        @if (($staff || $executor) && !$order->prepaid)
            <button class="btn-danger" type="button" wire:click="change('cancelled')"
                wire:confirm="Отменить услугу?" wire:loading.attr="disabled">Отменить</button>
        @endif
    @endif

    @foreach ($errors->all() as $message)
        <p role="alert" class="text-red-700">{{ $message }}</p>
    @endforeach
</article>
