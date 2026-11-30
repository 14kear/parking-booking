<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>@yield('title', 'Парковки') · Parking Booking</title>@vite(['resources/css/app.css', 'resources/js/app.js']) @livewireStyles
</head>

<body class="min-h-dvh bg-slate-50 text-slate-900">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-screen-2xl flex-wrap items-center justify-between gap-3 px-5 py-3">
            <a class="brand" href="{{ route('home') }}">Parking Booking</a>
            <nav class="flex flex-wrap gap-x-4 items-center">
                @auth
                    <span class="muted">{{ auth()->user()->name }} ·
                        {{ \App\Models\User::ROLES[auth()->user()->role] }}</span>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button
                            class="text-link">Выйти</button></form>
                @else<a class="text-link" href="{{ route('guest.lookup') }}">Найти бронь</a><a class="text-link"
                        href="{{ route('login') }}">Войти</a><a class="text-link"
                    href="{{ route('register') }}">Регистрация</a>@endauth
            </nav>
        </div>
    </header>
    <div class="shell @auth has-nav @endauth">
        @auth
            <nav class="side" aria-label="Разделы приложения">
                <a href="{{ route('home') }}">Главная</a>
                @if (auth()->user()->role !== 'employee')
                    <a href="{{ route('parkings.index') }}">Парковки</a>
                    <a
                        href="{{ route('bookings.index') }}">{{ auth()->user()->isStaff() ? 'Бронирования' : 'Мои бронирования' }}</a>
                    <a
                        href="{{ route('vehicles.index') }}">{{ auth()->user()->isStaff() ? 'Автомобили' : 'Мои автомобили' }}</a>
                    <a href="{{ route('payments') }}">История платежей</a>
                @endif
                <a
                    href="{{ route('services.index') }}">{{ auth()->user()->role === 'employee' ? 'Мои задания' : 'Дополнительные услуги' }}</a><a
                    href="{{ route('profile') }}">Профиль</a>
                @can('manage-parkings')
                    <div class="nav-label">Управление</div>
                    <a href="{{ route('ops.spaces') }}">Парковочные места</a><a
                        href="{{ route('ops.reservations') }}">Заявки на бронь</a><a
                        href="{{ route('ops.reservations', ['groups' => 1]) }}">Групповые бронирования</a>
                    <a href="{{ route('vehicles.index', ['pending' => 1]) }}">Проверка допуска</a><a
                        href="{{ route('residents') }}">Местные жители</a><a href="{{ route('ops.audit') }}">История
                        действий</a>
                @endcan
                @can('manage-users')
                    <a href="{{ route('users.index') }}">Пользователи</a><a
                        href="{{ route('users.index', ['employees' => 1]) }}">Сотрудники</a><a
                        href="{{ route('ops.settings') }}">Настройки</a>
                @endcan
        </nav>@endauth
        <main @class([
            'main-pane',
            'auth-pane' => request()->routeIs('login', 'register'),
        ])>
            @unless (request()->routeIs('login', 'register'))
                <h1>@yield('title')</h1>
            @endunless
            @if (session('success'))
                <p class="notice" role="status">{{ session('success') }}</p>
            @endif
            @unless (request()->routeIs('login', 'register'))
                @include('partials.errors')
            @endunless
            @yield('content')
        </main>
    </div>
    @livewireScripts
</body>

</html>
