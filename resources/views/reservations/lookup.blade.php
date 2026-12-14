@extends('layouts.app')
@section('title', 'Найти гостевую бронь')
@section('content')
    <form class="card max-w-xl space-y-4" method="POST">
        @csrf
        <label>Номер брони
            <input class="field" name="number" required>
        </label>
        <label>Код доступа
            <input type="password" class="field" name="code" required>
        </label>
        <button class="btn">Открыть бронь</button>
    </form>
@endsection
