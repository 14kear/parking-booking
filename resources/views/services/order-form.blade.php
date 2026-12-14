@php
    $start = $item->starts_at->max(now()->addMinute()->startOfMinute());
    $available = $services->filter(
        fn($service) => $start->addMinutes($service->duration_minutes)->lte($item->ends_at),
    );
@endphp
@if ($available->isNotEmpty())
    <details class="card">
        <summary>Заказать услугу на место {{ $item->parkingSpace->number }}</summary>
        <form method="POST" action="{{ route('services.order', $item) }}" class="space-y-3 mt-4">
            @csrf
            <label>Услуга
                <select class="field" name="service_id" required>
                    @foreach ($available as $service)
                        <option value="{{ $service->id }}">{{ $service->name }} · {{ $service->price }} ₽ ·
                            {{ $service->duration_minutes }} мин</option>
                    @endforeach
                </select>
            </label>
            <label>Желаемое время
                <input type="datetime-local" class="field" required name="desired_at"
                    value="{{ $start->timezone(config('parking.timezone'))->format('Y-m-d\TH:i') }}">
            </label>
            <label>Автомобиль и комментарий
                <input class="field" name="comment" maxlength="500">
            </label>
            <button class="btn-secondary">Заказать с оплатой на месте</button>
        </form>
    </details>
@endif
