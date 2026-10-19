@extends('layouts.app')

@section('title', $registering ? 'Регистрация' : 'Вход')

@section('content')
    <form method="POST"
          action="{{ route($registering ? 'register.store' : 'login.store') }}"
          class="mx-auto w-full max-w-md space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        @csrf

        <div class="pb-2 text-center">
            <h1 class="text-2xl font-bold tracking-tight">
                {{ $registering ? 'Создать аккаунт' : 'Вход в аккаунт' }}
            </h1>

            <p class="mt-2 text-sm text-slate-600">
                {{ $registering ? 'Заполните данные для регистрации.' : 'Укажите свой email и пароль.' }}
            </p>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-lg bg-red-50 p-4 text-red-800">
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($registering)
            <div>
                <label for="name" class="mb-2 block font-medium">Имя</label>

                <input id="name"
                       name="name"
                       type="text"
                       value="{{ old('name') }}"
                       autocomplete="name"
                       maxlength="255"
                       required
                       class="min-h-12 w-full rounded-xl border border-slate-400 px-3 py-2.5 text-base outline-none transition-shadow focus:border-blue-600 focus:ring-4 focus:ring-blue-100 motion-reduce:transition-none">
            </div>
        @endif

        <div>
            <label for="email" class="mb-2 block font-medium">Email</label>

            <input id="email"
                   name="email"
                   type="email"
                   value="{{ old('email') }}"
                   autocomplete="username"
                   maxlength="255"
                   required
                   class="min-h-12 w-full rounded-xl border border-slate-400 px-3 py-2.5 text-base outline-none transition-shadow focus:border-blue-600 focus:ring-4 focus:ring-blue-100 motion-reduce:transition-none">
        </div>

        <div>
            <label for="password" class="mb-2 block font-medium">Пароль</label>

            <input id="password"
                   name="password"
                   type="password"
                   autocomplete="{{ $registering ? 'new-password' : 'current-password' }}"
                   required
                   class="min-h-12 w-full rounded-xl border border-slate-400 px-3 py-2.5 text-base outline-none transition-shadow focus:border-blue-600 focus:ring-4 focus:ring-blue-100 motion-reduce:transition-none">

            @if ($registering)
                <p class="mt-1 text-sm text-slate-600">
                    Минимум 8 символов.
                </p>
            @endif
        </div>

        @if ($registering)
            <div>
                <label for="password_confirmation" class="mb-2 block font-medium">
                    Повторите пароль
                </label>

                <input id="password_confirmation"
                       name="password_confirmation"
                       type="password"
                       autocomplete="new-password"
                       required
                       class="min-h-12 w-full rounded-xl border border-slate-400 px-3 py-2.5 text-base outline-none transition-shadow focus:border-blue-600 focus:ring-4 focus:ring-blue-100 motion-reduce:transition-none">
            </div>
        @endif

        <button type="submit"
                class="flex min-h-12 w-full cursor-pointer items-center justify-center rounded-xl bg-blue-600 px-4 font-semibold text-white transition-colors hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 motion-reduce:transition-none">
            {{ $registering ? 'Зарегистрироваться' : 'Войти' }}
        </button>

        <p class="border-t border-slate-100 pt-4 text-center text-sm">
            <a href="{{ route($registering ? 'login' : 'register') }}"
               wire:navigate
               class="inline-flex min-h-11 items-center rounded px-2 font-medium text-blue-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                {{ $registering ? 'Уже есть аккаунт? Войти' : 'Создать аккаунт' }}
            </a>
        </p>
    </form>
@endsection
