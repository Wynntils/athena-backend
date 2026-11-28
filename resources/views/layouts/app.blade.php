<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="dark light">
    <title>@yield('title', 'Crash reports') · Athena</title>
    <link rel="icon" href="https://cdn.wynntils.com/athena_logo_1600x1600.png">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="{{ asset('css/athena.css') }}">
    @stack('header')
</head>
<body>

<header class="app-bar">
    <a class="app-brand" href="{{ auth()->check() ? route('crash.index') : route('auth.login') }}">
        <img src="https://cdn.wynntils.com/athena_logo_1600x1600.png" alt="">
        Athena <span>Wynntils</span>
    </a>

    @auth
        <nav class="app-nav" aria-label="Main">
            <a class="{{ Route::is('crash.*') && ! Route::is('crash.ignored.*') ? 'active' : '' }}" href="{{ route('crash.index') }}">Crash reports</a>
            <a class="{{ Route::is('crash.ignored.*') ? 'active' : '' }}" href="{{ route('crash.ignored.index') }}">Ignore list</a>
        </nav>

        <div class="app-user dropdown">
            <button class="app-user-button" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="app-avatar">{{ str(Auth::user()->username)->substr(0, 1) }}</span>
                <span class="app-username">{{ Auth::user()->username }}</span>
                <i class="bi bi-chevron-down small" aria-hidden="true"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ route('user.getInfo', ['user' => Auth::id()]) }}">Profile</a></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form action="{{ route('auth.logout') }}" method="post">
                        @csrf
                        <button type="submit" class="dropdown-item">Sign out</button>
                    </form>
                </li>
            </ul>
        </div>
    @endauth
</header>

<main class="app-main">
    @yield('content')
</main>

@stack('modals')

<script src="{{ asset('js/app.js') }}"></script>

@stack('scripts')
</body>
</html>
