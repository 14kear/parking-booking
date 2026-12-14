@extends('layouts.app')
@section('title', 'Мой профиль')
@section('content')
    <form method="POST" class="max-w-3xl space-y-4">
        @csrf
        @method('PUT')
        <section class="card space-y-4">
            <div class="row">
                <h2>{{ $user->email }}</h2>
                <span class="badge">{{ \App\Models\User::ROLES[$user->role] }}</span>
            </div>
            <label>Имя
                <input class="field" name="name" value="{{ old('name', $user->name) }}" maxlength="255"
                    autocomplete="name" required>
            </label>
        </section>
        @if ($user->role === 'client')
            <section class="card space-y-4">
                <div class="row">
                    <h2>Скидка на парковку</h2>
                    <strong class="badge">{{ $user->discountFor($settings) }}%</strong>
                </div>
                <p class="muted">Для жителей города {{ $settings->city }} ({{ $settings->country }}) действует
                    скидка {{ $settings->discount }}% после проверки адреса.
                    @if ($user->personal_discount)
                        Ваша персональная скидка {{ $user->personal_discount }}%. При бронировании применяется
                        наибольшая.
                    @endif
                </p>
                <div class="form-grid">
                    @foreach (['country' => 'Страна', 'city' => 'Город', 'address' => 'Адрес проживания'] as $key => $label)
                        <label @class(['sm:col-span-2' => $key === 'address'])>{{ $label }}
                            <input class="field" name="{{ $key }}" value="{{ old($key, $user->$key) }}"
                                maxlength="{{ $key === 'address' ? 255 : 100 }}">
                        </label>
                    @endforeach
                </div>
                <p>Статус местного жителя — {{ mb_strtolower($user::VERIFICATIONS[$user->resident_status]) }}.
                    {{ $user->resident_reason }}</p>
                <label class="flex items-center gap-3">
                    <input type="checkbox" name="apply" value="1" @checked(old('apply'))> Отправить
                    адрес менеджеру на проверку</label>
                @if ($user->resident_status === 'approved')
                    <p class="muted">Если адрес изменится, его нужно будет подтвердить заново.</p>
                @endif
            </section>
        @endif
        <button class="btn">Сохранить профиль</button>
    </form>
@endsection
