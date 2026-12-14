@php
    $links = match ($user->role) {
        'admin' => [
            'dashboard' => 'Обзор',
            'users.index' => 'Пользователи',
            'services.index' => 'Справочник услуг',
        ],
        'manager' => [
            'dashboard' => 'Обзор',
            'parkings.index' => 'Парковки и места',
            'ops.reservations' => 'Заявки на бронь',
            'bookings.index' => 'Брони по местам',
            'payments' => 'Платежи',
            'services.index' => 'Заказы услуг',
            'shifts.index' => 'Смены и нагрузка',
            'vehicles.index' => 'Автомобили и допуск',
            'residents' => 'Проверка адресов',
            'ops.settings' => 'Скидки и резерв',
            'ops.audit' => 'История действий',
        ],
        'employee' => [
            'dashboard' => 'Обзор',
            'services.index' => 'Мои задания',
            'shifts.index' => 'Мои смены',
        ],
        default => [
            'parkings.index' => 'Парковки',
            'bookings.index' => 'Мои брони',
            'vehicles.index' => 'Мои автомобили',
            'services.index' => 'Услуги',
            'payments' => 'Платежи',
        ],
    };
    $links['profile'] = 'Профиль';
@endphp
<nav class="side" id="sections" aria-label="Основное меню">
    <div class="nav-label">{{ $user::ROLES[$user->role] }}</div>
    @foreach ($links as $route => $title)
        <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>
            {{ $title }}
        </a>
    @endforeach
    <form class="lg:hidden" method="POST" action="{{ route('logout') }}">
        @csrf
        <button>Выйти</button>
    </form>
</nav>
