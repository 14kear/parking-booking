<form class="mt-4 grid gap-3" action="{{ $shift ? route('shifts.update', $shift) : route('shifts.store') }}"
    method="POST">
    @csrf
    @if ($shift)
        @method('PUT')
    @endif
    <label>Сотрудник
        <select name="employee_id" required class="field">
            @foreach ($employees as $person)
                <option value="{{ $person->id }}" @selected($person->id === $shift?->employee_id)>{{ $person->name }} ·
                    {{ $person->email }}</option>
            @endforeach
        </select>
    </label>
    <label>Начало смены
        <input class="field" type="datetime-local" required name="starts_at"
            value="{{ $shift?->starts_at->tz($tz)->format('Y-m-d\TH:i') }}">
    </label>
    <label>Конец смены
        <input class="field" type="datetime-local" required name="ends_at"
            value="{{ $shift?->ends_at->tz($tz)->format('Y-m-d\TH:i') }}">
    </label>
    <button class="btn">{{ $shift ? 'Сохранить изменения' : 'Добавить смену' }}</button>
</form>
@if ($shift)
    <form method="POST" action="{{ route('shifts.destroy', $shift) }}"
        onsubmit="return confirm('Удалить эту смену?')">
        @csrf
        @method('DELETE')
        <button class="btn-danger">Удалить смену</button>
    </form>
@endif
