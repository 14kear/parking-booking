<form enctype="multipart/form-data" method="POST" action="{{ route('bookings.store') }}" class="space-y-5"
    wire:poll.20s>
    @csrf
    <input type="hidden" name="parking_id" value="{{ $parkingId }}"><input type="hidden" name="request_token"
        value="{{ $token }}">
    @foreach ($selected as $id)
        <input type="hidden" name="spaces[]" value="{{ $id }}">
    @endforeach
    <div class="card">
        <p class="muted">{{ $parking->address }} · {{ config('parking.timezone') }}</p>
        <div class="form-grid mt-4">
            <label>Начало<input type="datetime-local" class="field" name="starts_at" wire:model.live="startsAt"
                    required></label>
            <label>Окончание<input type="datetime-local" class="field" name="ends_at" wire:model.live="endsAt"
                    required></label>
        </div>
    </div>
    <div class="card space-y-4">
        <div class="row">
            <h2>Карта мест</h2><span wire:loading role="status">Обновляем карту…</span>
        </div>
        <p class="muted">Выберите одно или несколько мест. Стоимость указана за выбранный период.</p>
        <div class="legend">
            @foreach (['Свободно', 'Выбрано', 'Временный резерв', 'Забронировано', 'Занято', 'Недоступно', 'Специальное'] as $label)
                <span data-state="{{ $label }}">{{ $label }}</span>
            @endforeach
        </div>
        @if ($message)
            <p role="alert">{{ $message }}</p>
        @endif
        @forelse($spaces->groupBy('floor') as $floor=>$level)
            <section wire:key="floor-{{ $floor }}">
                <h3>{{ $floor == 0 ? 'Улица' : 'Уровень ' . $floor }}</h3>
                <div class="map-scroll" tabindex="0" aria-label="Схема мест">
                    <div class="space-map" style="--cols:{{ max(1, $level->max('map_col')) }}">
                        @foreach ($level as $space)
                            @php($state = $states[$space->id] ?? 'Недоступно')
                            <label wire:key="space-{{ $space->id }}" class="map-cell"
                                data-state="{{ $state }}"
                                style="grid-row:{{ (int) $space->map_row }};grid-column:{{ (int) $space->map_col }}">
                                <input type="checkbox" value="{{ $space->id }}" wire:model.live="selected"
                                    @disabled(!in_array($state, ['Свободно', 'Выбрано']) || ($space->is_accessible && !auth()->check()))>
                                <strong>{{ $space->number }}</strong><span>{{ $state }}</span>
                                @if ($space->is_accessible)
                                    <span class="rounded px-1" data-state="Специальное">Специальное</span>
                                @endif
                                <small>{{ $prices[$space->id] ?? '—' }} ₽ · {{ $space->hourly_rate }}
                                    ₽/ч</small>
                                @if (!$space->is_active && $space->closure_reason)
                                    <small>{{ $space->closure_reason }}</small>
                                @endif
                                @if ($blocks->has($space->id))
                                    <small>{{ $blocks[$space->id]->reason }}</small>
                                @endif
                            </label>
                        @endforeach
                    </div>
                </div>
            </section>
        @empty<p>На этой парковке пока нет мест.</p>
        @endforelse
    </div>
    <div class="card space-y-4">
        <h2>Данные для бронирования</h2>
        @auth
            <label>Автомобиль @if ($primary)
                    · место {{ $primary->number }}
                @endif
                <select name="vehicle_id" class="field" required>
                    <option value="">Выберите автомобиль</option>
                    @foreach ($vehicles as $vehicle)
                        <option value="{{ $vehicle->id }}" @selected(old('vehicle_id') == $vehicle->id)>{{ $vehicle->plate }} ·
                            {{ $vehicle->brand }} ·
                            {{ \App\Models\Vehicle::ACCESSIBILITY_STATUSES[$vehicle->accessibility_status] }}
                        </option>
                    @endforeach
                </select>
            </label>
            @foreach ($chosen as $other)
                @if ($other->id !== $primary->id)
                    <label>Автомобиль · место {{ $other->number }}<select class="field"
                            name="vehicles[{{ $other->id }}]" @required($other->is_accessible)>
                            <option value="">Выберите при необходимости</option>
                            @foreach ($vehicles as $vehicle)
                                <option value="{{ $vehicle->id }}">{{ $vehicle->plate }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
            @endforeach
            @if ($chosen->contains('is_accessible', true))
                <label>Подтверждение для специального места<input class="field" type="file" name="proof"
                        accept="image/jpeg,image/png,image/webp"></label>
                <p class="muted">Если допуск уже подтверждён или документ на проверке, повторно загружать его не
                    нужно.</p>
            @endif
            <a class="text-link" href="{{ route('vehicles.index') }}">Мои автомобили и заявка на специальное
                место</a>
        @else
            <div class="form-grid"><label>Имя<input class="field" name="guest_name" autocomplete="name"
                        value="{{ old('guest_name') }}" required></label><label>Телефон<input class="field"
                        name="guest_phone" type="tel" autocomplete="tel" value="{{ old('guest_phone') }}"
                        required></label></div>
        @endauth
        @if ($services->isNotEmpty())
            <h3>Дополнительные услуги</h3>
            <div class="flex flex-wrap gap-4">
                @foreach ($services as $service)
                    <label wire:key="extra-{{ $service->id }}"><input type="checkbox" name="services[]"
                            value="{{ $service->id }}" wire:model.live="extras"> {{ $service->name }} ·
                        {{ $service->price }} ₽</label>
                @endforeach
            </div>
            @if ($extras)
                <div class="form-grid"><label>Место для услуги<select class="field" name="service_space">
                            @foreach ($chosen as $space)
                                <option value="{{ $space->id }}">{{ $space->number }}</option>
                            @endforeach
                        </select>
                    </label><label>Желаемое время<input class="field" type="datetime-local" name="desired_at"
                            value="{{ $startsAt }}"></label></div><label>Комментарий об автомобиле или
                    услуге<input class="field" name="comment" maxlength="500"></label>
            @endif
        @endif
        @if ($selectionChanged)
            <p role="alert">Доступность выбранных мест изменилась. Очистите выбор и укажите свободные места.
            </p><button type="button" class="btn-secondary" wire:click="$set('selected', [])">Очистить
                выбор</button>
        @endif
        <div class="row">
            <div><strong>Итого {{ $total }} ₽</strong>
                @if ($discount)
                    <p class="muted">Скидка на парковку {{ $discount }}%</p>
                @endif
            </div><button class="btn" wire:loading.attr="disabled"
                @disabled(!$selected || $message || $selectionChanged)>Зарезервировать</button>
        </div>
    </div>
</form>
