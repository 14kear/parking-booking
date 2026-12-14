@php
    $maximum = max(array_map(fn($i) => array_sum(array_column($series, $i)), array_keys($labels)));
    $stride = (int) ceil(count($labels) / 6);
@endphp
@if ($maximum)
    <div class="dash-chart">
        <div class="dash-axis" aria-hidden="true">
            <span>{{ $maximum }}</span>
            <span>0</span>
        </div>
        @foreach ($labels as $i => $date)
            <div class="dash-column" tabindex="0" role="img"
                aria-label="{{ $date }} · {{ collect($series)->map(fn($values, $name) => $name . ' ' . $values[$i])->join(', ') }}">
                @foreach ($series as $values)
                    <span class="dash-color-{{ $loop->index }}"
                        style="height: {{ ($values[$i] / $maximum) * 100 }}%">
                    </span>
                @endforeach
                @if ($loop->last || ($i % $stride === 0 && count($labels) - $i > $stride))
                    <small aria-hidden="true">{{ $date }}</small>
                @endif
                <div class="dash-tip" aria-hidden="true">
                    <strong>{{ $date }}</strong>
                    @foreach ($series as $name => $values)
                        <div>{{ $name }} · {{ $values[$i] }}</div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
@else
    <p class="muted dash-empty">За выбранный период данных нет</p>
@endif
