@extends('layouts.app')
@section('title', 'Ограничения · место ' . $space->number)
@section('content')
    <form class="card space-y-4" method="POST" action="{{ route('blocks.store', $space) }}"
        onsubmit="return confirm('Закрыть место на указанный период?')">
        @csrf
        <label>Причина
            <select class="field" name="reason">
                @foreach (\App\Models\SpaceBlock::REASONS as $reason)
                    <option>{{ $reason }}</option>
                @endforeach
            </select>
        </label>
        <label>Другая причина
            <input class="field" name="detail" maxlength="120">
        </label>
        <div class="form-grid">
            <label>С какого времени (по умолчанию сейчас)
                <input class="field" name="starts_at" type="datetime-local">
            </label>
            <label>До какого времени (можно оставить пустым)
                <input class="field" name="ends_at" type="datetime-local">
            </label>
        </div>
        <button class="btn">Закрыть место</button>
    </form>
    <div class="card">
        @forelse($blocks as $block)
            <div class="line">
                <div>
                    <b>{{ $block->reason }}</b>
                    <small>{{ \Carbon\Carbon::parse($block->starts_at)->tz(config('parking.timezone'))->format('d.m.Y H:i') }}
                        —
                        {{ $block->ends_at ? \Carbon\Carbon::parse($block->ends_at)->tz(config('parking.timezone'))->format('d.m.Y H:i') : 'без срока' }}</small>
                </div>
                @if (!$block->released_at)
                    <form method="POST" action="{{ route('blocks.release', $block) }}">
                        @csrf
                        @method('DELETE')
                        <button class="btn-secondary">Снять ограничение</button>
                    </form>
                @else<span>Снято</span>
                @endif
            </div>
        @empty
            <p>Ограничений пока нет.</p>
        @endforelse
    </div>
@endsection
