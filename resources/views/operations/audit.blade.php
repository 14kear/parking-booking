@extends('layouts.app')
@section('title', 'История действий')
@section('content')
    <div class="card">
        @forelse($logs as $log)
            <div class="line">
                <div>
                    <b>{{ $log->action }}</b>
                    <small>{{ $log->actor?->name ?? 'Гость или система' }} ·
                        {{ $log::SUBJECTS[$log->subject_type] ?? $log->subject_type }}
                        №{{ $log->subject_id }}</small>
                    <span>{{ $log->displayValue($log->old_value) }} →
                        {{ $log->displayValue($log->new_value) }}</span>
                </div>
                <small>{{ \Carbon\Carbon::parse($log->created_at)->tz(config('parking.timezone'))->format('d.m.Y H:i') }}</small>
            </div>
        @empty
            <p>История пока пуста.</p>
        @endforelse
    </div>
    {{ $logs->links() }}
@endsection
