@extends('layouts.app')
@section('title', 'Мой профиль')
@section('content')
    <form method="POST" class="card max-w-2xl space-y-4">@csrf @method('PUT')
        <p>{{ $user->email }} · {{ \App\Models\User::ROLES[$user->role] }}</p>
        @foreach (['name' => 'Имя', 'country' => 'Страна', 'city' => 'Город', 'address' => 'Адрес проживания'] as $key => $label)
            <label>{{ $label }}<input class="field" name="{{ $key }}"
                    value="{{ old($key, $user->$key) }}" required></label>
        @endforeach
        <h2>Скидка местного жителя</h2>
        <p>{{ \App\Models\User::VERIFICATIONS[$user->resident_status] }} {{ $user->resident_reason }}</p>
        <label><input type="checkbox" name="apply" value="1"> Отправить адрес менеджеру на проверку</label>
        <button class="btn">Сохранить профиль</button>
    </form>
@endsection
