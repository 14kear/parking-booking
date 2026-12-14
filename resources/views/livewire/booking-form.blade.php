<div>
    @if ($vehicles->isEmpty())
        <div class="card space-y-4">
            <p>Сначала добавьте автомобиль в свой аккаунт</p>
            <a href="{{ route('vehicles.create') }}" class="btn">Добавить автомобиль</a>
        </div>
    @else
        <form method="POST"
            action="{{ $booking ? route('bookings.update', $booking) : route('bookings.store') }}"
            class="space-y-6">
            @csrf
            @if ($booking)
                @method('PUT')
            @endif
            <input type="hidden" name="request_token" value="{{ $requestToken }}">
            <input type="hidden" name="version" value="{{ $version }}">
            <div class="card space-y-5">
                @if ($booking && auth()->id() !== $owner->id)
                    <p class="text-slate-600">Клиент: {{ $owner->name }} · {{ $owner->email }}</p>
                @endif
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="parking" class="label">Парковка</label>
                        <select id="parking" name="parking_id" wire:model.live="parkingId" class="field"
                            required>
                            <option value="">Выберите парковку</option>
                            @foreach ($parkings as $parking)
                                <option value="{{ $parking->id }}">{{ $parking->name }} —
                                    {{ $parking->address }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="vehicle" class="label">Автомобиль</label>
                        <select id="vehicle" name="vehicle_id" wire:model.live="vehicleId" class="field"
                            required>
                            <option value="">Выберите автомобиль</option>
                            @foreach ($vehicles as $item)
                                <option value="{{ $item->id }}">{{ $item->plate }} · {{ $item->brand }}
                                    {{ $item->model }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="starts_at" class="label">Начало</label>
                        <input id="starts_at" name="starts_at" type="datetime-local" wire:model.live="startsAt"
                            class="field" required>
                    </div>
                    <div>
                        <label for="ends_at" class="label">Окончание</label>
                        <input id="ends_at" name="ends_at" type="datetime-local" wire:model.live="endsAt"
                            class="field" required>
                    </div>
                </div>
                <p class="text-sm text-slate-600">Время: {{ config('parking.timezone') }}. От 30 минут до 30
                    дней. Стоимость рассчитывается поминутно</p>
                @if ($vehicle?->accessibility_status === 'approved')
                    <label class="flex min-h-11 items-center gap-3">
                        <input type="checkbox" wire:model.live="accessibleOnly" class="h-5 w-5 accent-blue-600">
                        Только места для людей с инвалидностью
                    </label>
                @else
                    <p class="text-sm text-slate-600">Для мест для людей с инвалидностью нужен допуск
                        автомобиля. Запросить его можно в разделе «Автомобили»</p>
                @endif
            </div>
            <div class="card space-y-4">
                <h2 class="text-xl font-semibold">Свободные места</h2>
                <p wire:loading role="status" class="text-sm text-blue-700">Обновляем список…</p>
                @if ($periodError)
                    <p role="status" class="text-red-800">{{ $periodError }}</p>
                @elseif (!$parkingId || !$vehicleId)
                    <p class="text-slate-600">Выберите парковку, автомобиль и период</p>
                @elseif ($spaces->isEmpty())
                    <p class="text-slate-600">На выбранное время подходящих мест нет. Измените период или
                        парковку</p>
                @else
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($spaces as $space)
                            <label wire:key="space-{{ $space->id }}"
                                class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-300 p-4 has-checked:border-blue-600 has-checked:bg-blue-50">
                                <input type="radio" name="parking_space_id" value="{{ $space->id }}"
                                    wire:model.live="parkingSpaceId" required
                                    class="mt-1 h-5 w-5 shrink-0 accent-blue-600">
                                <span>
                                    <span class="block font-semibold">Место {{ $space->number }}</span>
                                    <span
                                        class="block text-sm text-slate-600">{{ $space->floor === 0 ? 'Улица' : 'Уровень ' . $space->floor }}</span>
                                    <span class="block">{{ $space->hourly_rate }} ₽/час</span>
                                    @if ($space->is_accessible)
                                        <span class="mt-1 block text-sm text-blue-800">Для людей с
                                            инвалидностью</span>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif
                @if ($total)
                    <p class="text-xl font-semibold">Итого: {{ $total }} ₽</p>
                    <p class="text-sm text-slate-600">Доступность и цена повторно проверяются при подтверждении.
                        Оплата в приложении не предусмотрена</p>
                @endif
                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="btn" @disabled(!$total)
                        wire:loading.attr="disabled">{{ $booking ? 'Сохранить изменения' : 'Подтвердить бронь' }}</button>
                    <a href="{{ route('bookings.index') }}" class="btn-secondary">Назад</a>
                </div>
            </div>
        </form>
    @endif
</div>
