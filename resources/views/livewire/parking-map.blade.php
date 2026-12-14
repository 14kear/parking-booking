<form enctype="multipart/form-data" method="POST"
    @if ($canBook) action="{{ route('bookings.store') }}" @else onsubmit="return false" @endif
    class="space-y-5" wire:poll.20s>
    @if ($canBook)
        @csrf
        <input type="hidden" name="parking_id" value="{{ $parkingId }}">
        <input type="hidden" name="request_token" value="{{ $token }}">
        @foreach ($selected as $id)
            <input type="hidden" name="spaces[]" value="{{ $id }}">
        @endforeach
    @endif
    <div class="card space-y-4">
        <div class="row">
            <span>{{ $parking->address }}</span>
            <a href="{{ route('parkings.index') }}" class="text-link">Все парковки</a>
        </div>
        <div class="form-grid">
            <label>Заезд
                <input type="datetime-local" class="field" name="starts_at" wire:model.live="startsAt"
                    required>
            </label>
            <label>Выезд
                <input type="datetime-local" class="field" name="ends_at" wire:model.live="endsAt" required>
            </label>
        </div>
        <p class="muted">{{ config('parking.timezone') }} · от {{ config('parking.minimum_minutes') }} минут до
            {{ config('parking.maximum_days') }} дней</p>
    </div>
    <div class="card space-y-4">
        <div class="row">
            <h2>Карта мест</h2>
            <span wire:loading role="status">Обновляем карту…</span>
            <div class="legend">
                @foreach ($detailed ? ['Свободно', 'Временный резерв', 'Забронировано', 'Занято', 'Недоступно'] : ['Свободно', 'Занято'] as $label)
                    <span data-state="{{ $label }}">{{ $label }}</span>
                @endforeach
            </div>
        </div>
        @if ($message)
            <p role="alert" class="text-red-800">{{ $message }}</p>
        @else
            @if ($canBook && $spaces->isNotEmpty())
                @if (in_array('Свободно', $states, true))
                    <p class="muted">Отметьте до 30 мест. Цена указана за весь период.</p>
                @else
                    <p role="status">На это время нет свободных мест. Измените даты или выберите другую
                        парковку.</p>
                @endif
                @if (auth()->guest() && $spaces->contains('is_accessible', true))
                    <p class="muted">Для брони специального места <a class="text-link"
                            href="{{ route('login') }}">войдите в аккаунт</a> и подтвердите допуск автомобиля.
                    </p>
                @endif
            @endif
            @forelse ($spaces->groupBy('floor') as $floor => $level)
                <section wire:key="floor-{{ $floor }}" class="space-y-2">
                    <h3>{{ $floor == 0 ? 'Улица' : 'Уровень ' . $floor }}</h3>
                    <div class="map-scroll" tabindex="0" aria-label="Схема мест">
                        <div class="space-map" style="--cols:{{ max(1, $level->max('map_col')) }}">
                            @foreach ($level as $space)
                                <label wire:key="space-{{ $space->id }}" class="map-cell"
                                    data-state="{{ $states[$space->id] }}"
                                    style="grid-row:{{ (int) $space->map_row }};grid-column:{{ (int) $space->map_col }}">
                                    @if ($canBook)
                                        <input type="checkbox" value="{{ $space->id }}"
                                            wire:model.live="selected" @disabled($states[$space->id] !== 'Свободно' || (count($selected) >= 30 && !in_array($space->id, $selected)))>
                                    @endif
                                    <strong>{{ $space->number }}</strong>
                                    <span>{{ $states[$space->id] }}</span>
                                    @if ($space->is_accessible)
                                        <small class="font-semibold">Специальное место</small>
                                    @endif
                                    @if ($detailed || $states[$space->id] === 'Свободно')
                                        <span class="mt-auto font-medium">{{ $prices[$space->id] }} ₽</span>
                                        <small>{{ $space->hourly_rate }} ₽/ч</small>
                                    @endif
                                    @if ($detailed && !$space->is_active && $space->closure_reason)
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
            @empty
                <p>На этой парковке пока нет мест.</p>
            @endforelse
        @endif
    </div>
    @if ($canBook && auth()->check() && $vehicles->isEmpty())
        <div class="card row">
            <p>Для бронирования сначала добавьте автомобиль.</p>
            <a href="{{ route('vehicles.create') }}" class="btn">Добавить автомобиль</a>
        </div>
    @elseif ($canBook && $selected && !$message)
        @if ($selectionChanged)
            <div class="card row">
                <p role="alert">Доступность мест изменилась. Отметьте свободные места заново.</p>
                <button type="button" class="btn-secondary" wire:click="$set('selected', [])">Очистить
                    выбор</button>
            </div>
        @else
            <div class="card space-y-4">
                <div class="row">
                    <h2>Данные для бронирования</h2>
                    <span aria-live="polite">Места · {{ $chosen->pluck('number')->join(', ') }}</span>
                </div>
                @auth
                    @foreach ($chosen->sortByDesc(fn($space) => $space === $primary) as $space)
                        @php
                            $main = $space === $primary;
                            $required = $main || $space->is_accessible;
                            $selectedVehicle = $main ? old('vehicle_id') : old('vehicles.' . $space->id);
                        @endphp
                        <label wire:key="vehicle-{{ $space->id }}">Автомобиль · место {{ $space->number }}
                            <select class="field"
                                name="{{ $main ? 'vehicle_id' : 'vehicles[' . $space->id . ']' }}"
                                @required($required)>
                                <option value="">
                                    {{ $required ? 'Выберите автомобиль' : 'Выберите при необходимости' }}</option>
                                @foreach ($vehicles as $vehicle)
                                    <option value="{{ $vehicle->id }}" @selected($selectedVehicle == $vehicle->id)>
                                        {{ $vehicle->plate }} · {{ $vehicle->brand }} {{ $vehicle->model }}
                                        @if ($space?->is_accessible)
                                            ·
                                            {{ $vehicle::ACCESSIBILITY_STATUSES[$vehicle->accessibility_status] }}
                                        @endif
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                    @if ($chosen->contains('is_accessible', true))
                        <label>Подтверждение для специального места {{ $primary->number }}
                            <input class="field" type="file" name="proof"
                                accept="image/jpeg,image/png,image/webp">
                        </label>
                        <p class="muted">Если допуск уже подтверждён или документ на проверке, повторно загружать
                            его не
                            нужно. Принимаются JPG, PNG или WebP до 4 МБ.</p>
                        @if ($chosen->where('is_accessible', true)->count() > 1)
                            <p class="muted">Для остальных специальных мест заранее подайте заявки на допуск в
                                разделе автомобилей.</p>
                        @endif
                    @endif
                    <a class="text-link" href="{{ route('vehicles.index') }}">Мои автомобили и заявка на
                        специальное
                        место</a>
                @else
                    <div class="form-grid">
                        <label>Имя
                            <input class="field" name="guest_name" autocomplete="name"
                                value="{{ old('guest_name') }}" required>
                        </label>
                        <label>Телефон
                            <input class="field" name="guest_phone" type="tel" autocomplete="tel"
                                value="{{ old('guest_phone') }}" required>
                        </label>
                    </div>
                @endauth
                @if ($services->isNotEmpty())
                    <h3>Дополнительные услуги</h3>
                    <div class="map-extras form-grid">
                        @foreach ($services as $service)
                            <label wire:key="extra-{{ $service->id }}">
                                <input type="checkbox" name="services[]" value="{{ $service->id }}"
                                    wire:model.live="extras">
                                {{ $service->name }} ·
                                {{ $service->duration_minutes }} мин · {{ $service->price }} ₽</label>
                        @endforeach
                    </div>
                    @if ($extras)
                        <div class="form-grid">
                            <label>Место для услуги
                                <select class="field" name="service_space">
                                    @foreach ($chosen as $space)
                                        <option value="{{ $space->id }}" @selected(old('service_space') == $space->id)>
                                            {{ $space->number }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Желаемое время
                                <input class="field" type="datetime-local" name="desired_at"
                                    value="{{ old('desired_at', $startsAt) }}" min="{{ $startsAt }}"
                                    max="{{ $endsAt }}">
                            </label>
                        </div>
                        <p class="muted">Услуги должны завершиться до выезда. Их стоимость входит в сумму к
                            оплате.</p>
                        <label>Комментарий об автомобиле или услуге
                            <input class="field" name="comment" value="{{ old('comment') }}"
                                maxlength="500">
                        </label>
                    @endif
                @endif
                <div class="row map-summary">
                    <div aria-live="polite"><strong class="text-xl">Итого {{ $total }} ₽</strong>
                        @if ($discount)
                            <p class="muted">Скидка на парковку {{ $discount }}%</p>
                        @endif
                    </div>
                    <button class="btn" wire:loading.attr="disabled">Зарезервировать</button>
                </div>
            </div>
        @endif
    @endif
</form>
