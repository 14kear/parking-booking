@extends('layouts.app')
@section('title', 'Настройки бронирования')
@section('content')
    <form class="card space-y-4 max-w-xl" method="POST">
        @csrf @method('PUT')
        @foreach (['country' => 'Страна программы', 'city' => 'Город программы', 'discount' => 'Скидка местного жителя, %', 'hold_minutes' => 'Срок резерва, минут'] as $key => $label)
            <label>{{ $label }}<input class="field" name="{{ $key }}"
                    value="{{ old($key, $settings->$key) }}" required></label>
        @endforeach
        <button class="btn">Сохранить</button>
    </form>
@endsection
