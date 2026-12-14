@extends('layouts.app')
@section('title', 'Скидки и резерв')
@section('content')
    <form class="card space-y-4" method="POST" action="{{ route('ops.settings') }}">
        @csrf
        @method('PUT')
        <div class="row">
            <h2>Условия бронирования</h2>
            <a href="{{ route('residents') }}" class="text-link">Проверка адресов →</a>
        </div>
        <div class="form-grid">
            <label>Страна программы
                <input class="field" name="country" value="{{ old('country', $settings->country) }}" maxlength="100"
                    required>
            </label>
            <label>Город программы
                <input class="field" name="city" value="{{ old('city', $settings->city) }}" maxlength="100"
                    required>
            </label>
            <label>Скидка местного жителя, %
                <input class="field" name="discount" type="number" min="0" max="100"
                    value="{{ old('discount', $settings->discount) }}" required>
            </label>
            <label>Резерв до оплаты, мин
                <input class="field" name="hold_minutes" type="number" min="1" max="1440"
                    value="{{ old('hold_minutes', $settings->hold_minutes) }}" required>
            </label>
        </div>
        <button class="btn">Сохранить условия</button>
    </form>
    <section id="clients" class="card">
        <h2>Персональные скидки</h2>
        <p class="muted mt-2">Для новых броней действует бо́льшая из двух скидок. Услуги оплачиваются полностью.
            Чтобы убрать персональную скидку, укажите 0.</p>
        <form class="flex gap-2 my-4" action="{{ route('ops.settings') }}#clients">
            <input class="field" type="search" name="q" aria-label="Имя или почта клиента"
                placeholder="Имя или почта клиента" value="{{ request('q') }}" maxlength="100">
            <button class="btn-secondary">Найти</button>
        </form>
        @forelse ($clients as $client)
            <form action="{{ route('ops.discount', $client) }}" method="POST" class="line">
                @csrf
                @method('PATCH')
                <div><strong>{{ $client->name }}</strong>
                    <small>{{ $client->email }}</small>
                </div>
                <span class="badge">Действует {{ $client->discountFor($settings) }}%</span>
                <div class="flex items-center gap-2">
                    <label class="max-w-24">
                        <span class="sr-only">Скидка для {{ $client->name }}</span>
                        <input class="field" name="personal_discount" type="number" min="0" max="100"
                            value="{{ $client->personal_discount }}" required>
                    </label> % <button class="btn-secondary">Применить</button>
                </div>
            </form>
        @empty
            <p>Клиенты не найдены.</p>
        @endforelse
        {{ $clients->fragment('clients')->links() }}
    </section>
@endsection
