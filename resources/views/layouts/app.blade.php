<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="{{ asset('parking.svg') }}" type="image/svg+xml">
    <title>@yield('title', 'Парковки') · Parking Booking</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>

<body>
    <header class="topbar">
        <div class="topbar-content">
            <a class="brand" href="{{ route('home') }}">
                <img src="{{ asset('parking.svg') }}" width="36" height="36" alt="">
                Parking Booking
            </a>
            @auth
                <nav aria-label="Аккаунт" class="account">
                    <a href="{{ route('profile') }}" class="profile-link">
                        <strong>{{ auth()->user()->name }}</strong>
                        <span class="muted">{{ auth()->user()->email }}</span>
                    </a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="text-link">Выйти</button>
                    </form>
                </nav>
                <button type="button" class="btn-secondary lg:hidden" aria-controls="sections"
                    aria-expanded="false" id="menu-button">Меню</button>
            @else
                <nav aria-label="Вход и бронирование" class="guest-links">
                    <a href="{{ route('guest.lookup') }}">Найти бронь</a>
                    <a href="{{ route('login') }}">Войти</a>
                    <a class="btn" href="{{ route('register') }}">Регистрация</a>
                </nav>
            @endauth
        </div>
    </header>
    <div @class(['shell', 'has-nav' => auth()->check()])>
        @auth
            @include('partials.navigation', ['user' => auth()->user()])
        @endauth
        <main @class([
            'main-pane',
            'auth-pane' => request()->routeIs('login', 'register'),
        ])>
            @unless (request()->routeIs('login', 'register'))
                <h1>@yield('title')</h1>
                @include('partials.errors')
            @endunless
            @if (session('success'))
                <p class="notice" role="status">{{ session('success') }}</p>
            @endif
            @yield('content')
        </main>
    </div>
    @livewireScripts
</body>

</html>
