@extends('layouts.app')
@section('title', 'Парковочные места')
@section('content')
    <div class="card">
        @forelse($parkings as $parking)
            <div class="line">
                <div><strong>{{ $parking->name }}</strong>
                    <small>{{ $parking->address }} ·
                        {{ $parking->spaces_count }} мест</small>
                </div>
                <a class="text-link" href="{{ route('parkings.spaces.index', $parking) }}">Управлять местами</a>
                <a class="text-link" href="{{ route('map', $parking) }}">Карта</a>
            </div>
        @empty
            <p>Парковок пока нет.</p>
        @endforelse
    </div>
    {{ $parkings->links() }}
@endsection
