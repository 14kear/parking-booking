@extends('layouts.app')
@section('title', 'Пользователи')
@section('content')
    <a href="{{ route('users.create') }}" class="btn">Добавить пользователя</a>
    <div class="space-y-4">
        @foreach ($users as $user)
            <article class="card flex flex-wrap items-center justify-between gap-4">
                <div class="space-y-1"><h2 class="text-lg font-semibold">{{ $user->name }}</h2><p class="break-all text-slate-600">{{ $user->email }}</p><p class="text-sm">{{ \App\Models\User::ROLES[$user->role] }} · автомобилей: {{ $user->vehicles_count }} · броней: {{ $user->bookings_count }}</p></div>
                <div class="flex gap-2"><a href="{{ route('users.edit', $user) }}" class="btn-secondary">Изменить</a>
                    @if ($user->id !== auth()->id())<form method="POST" action="{{ route('users.destroy', $user) }}" onsubmit="return confirm('Удалить пользователя?')">@csrf @method('DELETE')<button class="btn-danger">Удалить</button></form>@endif
                </div>
            </article>
        @endforeach
    </div>
    {{ $users->links() }}
@endsection
