@extends('layouts.app')
@section('title', $user->exists ? 'Изменить пользователя' : 'Добавить пользователя')
@section('content')
    <form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}"
        class="card max-w-2xl space-y-5">
        @csrf
        @if ($user->exists)
            @method('PUT')
        @endif
        <div>
            <label for="name" class="label">Имя</label>
            <input id="name" name="name" value="{{ old('name', $user->name) }}" maxlength="255" required
                class="field">
        </div>
        <div>
            <label for="email" class="label">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}"
                maxlength="255" required class="field">
        </div>
        <div>
            <label for="role" class="label">Роль</label>
            <select id="role" name="role" class="field" required>
                @foreach (\App\Models\User::ROLES as $value => $label)
                    <option value="{{ $value }}" @selected(old('role', $user->role ?? 'client') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="password" class="label">{{ $user->exists ? 'Новый пароль' : 'Пароль' }}</label>
            <input id="password" type="password" name="password" autocomplete="new-password" @required(!$user->exists)
                class="field">
            <p class="mt-1 text-sm text-slate-600">Минимум 8
                символов{{ $user->exists ? '. Оставьте пустым, чтобы сохранить текущий пароль' : '' }}</p>
        </div>
        <div>
            <label for="password_confirmation" class="label">Повторите пароль</label>
            <input id="password_confirmation" type="password" name="password_confirmation"
                autocomplete="new-password" @required(!$user->exists) class="field">
        </div>
        <div class="flex gap-3">
            <button class="btn">Сохранить</button>
            <a href="{{ route('users.index') }}" class="btn-secondary">Назад</a>
        </div>
    </form>
@endsection
