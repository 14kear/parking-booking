@extends('layouts.app')
@section('title', auth()->user()->isStaff() ? 'Автомобили клиентов' : 'Мои автомобили')
@section('content')
    <div class="flex flex-wrap gap-3">
        <a href="{{ route('vehicles.create') }}" class="btn">Добавить свой автомобиль</a>
        @can('review-accessibility')
            <a href="{{ route('vehicles.index') }}" class="btn-secondary">Все автомобили</a>
            <a href="{{ route('vehicles.index', ['pending' => 1]) }}" class="btn-secondary">Заявки на допуск</a>
        @endcan
    </div>
    <div class="grid gap-5 md:grid-cols-2">
        @forelse ($vehicles as $vehicle)
            <article class="card space-y-3">
                <h2 class="text-xl font-semibold">{{ $vehicle->plate }}</h2>
                <p>{{ $vehicle->brand }} {{ $vehicle->model }}</p>
                @if (auth()->user()->isStaff())<p class="text-sm text-slate-600">{{ $vehicle->user->name }} · {{ $vehicle->user->email }}</p>@endif
                <p class="text-sm">Места для людей с инвалидностью: {{ \App\Models\Vehicle::ACCESSIBILITY_STATUSES[$vehicle->accessibility_status] }}</p>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('vehicles.edit', $vehicle) }}" class="btn-secondary">Изменить</a>
                    <form method="POST" action="{{ route('vehicles.destroy', $vehicle) }}" onsubmit="return confirm('Удалить автомобиль?')">
                        @csrf @method('DELETE')<button class="btn-danger">Удалить</button>
                    </form>
                </div>
                @can('review-accessibility')
                    @if ($vehicle->accessibility_status !== 'none')
                        <form method="POST" action="{{ route('vehicles.review', $vehicle) }}" class="flex flex-wrap gap-2 border-t border-slate-200 pt-3">
                            @csrf @method('PATCH')
                            @if ($vehicle->accessibility_status === 'pending')<button name="accessibility_status" value="approved" class="btn">Подтвердить допуск</button>@endif
                            <button name="accessibility_status" value="none" class="btn-danger">{{ $vehicle->accessibility_status === 'pending' ? 'Отклонить' : 'Отозвать допуск' }}</button>
                        </form>
                    @endif
                @endcan
            </article>
        @empty
            <p class="card md:col-span-2">Автомобилей пока нет</p>
        @endforelse
    </div>
    {{ $vehicles->links() }}
@endsection
