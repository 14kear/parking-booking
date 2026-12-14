@extends('layouts.app')
@section('title', 'Пользователи')
@section('content')
    <div class="row">
        <nav class="flex flex-wrap gap-2">
            <a class="{{ request()->boolean('employees') ? 'btn-secondary' : 'btn' }}"
                href="{{ route('users.index') }}">Все</a>
            <a class="{{ request()->boolean('employees') ? 'btn' : 'btn-secondary' }}"
                href="{{ route('users.index', ['employees' => 1]) }}">Сотрудники услуг</a>
        </nav>
        <a href="{{ route('users.create') }}" class="btn">Добавить пользователя</a>
    </div>
    <section class="card">
        @forelse ($users as $user)
            <article class="line">
                <div class="flex-1 basis-60">
                    <strong>{{ $user->name }}</strong>
                    <small>{{ $user->email }}</small>
                </div>
                <span class="badge">{{ $user::ROLES[$user->role] }}</span>
                <div class="flex flex-wrap gap-1 md:w-52">
                    <a href="{{ route('users.edit', $user) }}" class="btn-secondary">Изменить</a>
                    @if ($user->id !== auth()->id())
                        <form method="POST" action="{{ route('users.destroy', $user) }}"
                            onsubmit="return confirm('Удалить пользователя?')">
                            @csrf
                            @method('DELETE')
                            <button class="btn-danger">Удалить</button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <p>Сотрудников пока нет. Создайте пользователя с ролью «Сотрудник услуг».</p>
        @endforelse
    </section>
    {{ $users->links() }}
@endsection
