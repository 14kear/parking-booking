<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Парковки')</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="flex min-h-dvh flex-col bg-slate-100 font-sans text-slate-900">
    <header class="shrink-0 border-b border-slate-200 bg-white">
        <nav class="mx-auto flex min-h-16 max-w-5xl flex-wrap items-center justify-between gap-4 px-6 py-3">
            <a href="{{ route('parkings.index') }}"

            class="text-xl font-bold text-blue-700 hover:underline">
                Парковки
            </a>

            <div class="flex flex-wrap items-center gap-4">
                @auth
                    <a href="{{ route('bookings.index') }}" class="inline-flex min-h-11 items-center text-blue-700 hover:underline">Брони</a>
                    <a href="{{ route('vehicles.index') }}" class="inline-flex min-h-11 items-center text-blue-700 hover:underline">Автомобили</a>
                    @can('manage-users')<a href="{{ route('users.index') }}" class="inline-flex min-h-11 items-center text-blue-700 hover:underline">Пользователи</a>@endcan
                    <span class="text-sm text-slate-600">
                        {{ auth()->user()->name }}
                        · {{ \App\Models\User::ROLES[auth()->user()->role] }}
                    </span>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf

                        <button type="submit"
                                class="min-h-11 cursor-pointer rounded-lg px-3 text-blue-700 hover:bg-blue-50">
                            Выйти
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}"

                    class="inline-flex min-h-11 items-center text-blue-700 hover:underline">
                        Войти
                    </a>

                    <a href="{{ route('register') }}"

                    class="inline-flex min-h-11 items-center text-blue-700 hover:underline">
                        Регистрация
                    </a>
                @endauth
            </div>
        </nav>
    </header>

    @php($isAuthPage = request()->routeIs('login', 'register'))

    <main @class([
        'mx-auto w-full max-w-5xl px-4 sm:px-6',
        'flex flex-1 flex-col items-center justify-center gap-6 py-10' => $isAuthPage,
        'space-y-6 py-8' => ! $isAuthPage,
    ])>
        @unless ($isAuthPage)
            <h1 class="text-3xl font-bold">@yield('title')</h1>
        @endunless

        @if (session('success'))
            <p role="status" @class([
                'rounded-xl bg-green-100 p-4 text-green-900',
                'w-full max-w-md' => $isAuthPage,
            ])>
                {{ session('success') }}
            </p>
        @endif

        @unless ($isAuthPage) @include('partials.errors') @endunless
        @yield('content')
    </main>

    @livewireScripts
</body>
</html>
