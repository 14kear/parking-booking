<form class="space-y-3 mt-3" method="POST"
    action="{{ $entry ? route('services.edit', $entry) : route('services.add') }}">
    @csrf
    @if ($entry)
        @method('PUT')
    @endif
    <label>Название
        <input class="field" name="name" value="{{ $entry?->name }}" required>
    </label>
    <label>Стоимость, ₽
        <input class="field" type="number" min="0" step="0.01" name="price"
            value="{{ $entry?->price }}" required>
    </label>
    <input type="hidden" name="active" value="0">
    <label>
        <input type="checkbox" name="active" value="1" @checked($entry?->active ?? true)> Доступна для
        заказа</label>
    <button class="btn-secondary">Сохранить</button>
</form>
