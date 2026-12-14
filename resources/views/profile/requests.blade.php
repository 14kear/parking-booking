@extends('layouts.app')
@section('title', 'Проверка местных жителей')
@section('content')
    <p>Регион программы: {{ $settings->country }}, {{ $settings->city }}</p>
    @forelse($users as $user)
        <form method="POST" class="card space-y-3" action="{{ route('residents.review', $user) }}">
            @csrf
            @method('PATCH')
            <h2>{{ $user->name }}</h2>
            <p>{{ $user->country }}, {{ $user->city }}, {{ $user->address }}</p>
            <label>Причина отказа
                <input class="field" name="reason" maxlength="500">
            </label>
            <button class="btn" name="decision" value="approved">Подтвердить</button> <button class="btn-danger"
                name="decision" value="rejected">Отклонить</button>
        </form>
    @empty
        <div class="card">Нет заявок на проверку.</div>
    @endforelse {{ $users->links() }}
@endsection
