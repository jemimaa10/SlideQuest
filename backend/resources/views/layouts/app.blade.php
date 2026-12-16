<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · SlideQuest</title>
    <link rel="stylesheet" href="{{ asset('css/slidequest.css') }}">
    @stack('head')
</head>
<body class="@yield('body_class')">
    <header class="topbar">
        <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="brand">
            <span class="brand-mark">SQ</span> SlideQuest
        </a>
        @auth
            <nav class="nav">
                <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>{{ __('app.nav.dashboard') }}</a>
                <a href="{{ route('decks.index') }}" @class(['active' => request()->routeIs('decks.*', 'plays.*')])>{{ __('app.nav.decks') }}</a>
                <a href="{{ route('history.index') }}" @class(['active' => request()->routeIs('history.*')])>{{ __('app.nav.history') }}</a>
                <a href="{{ route('classes.index') }}" @class(['active' => request()->routeIs('classes.*')])>{{ __('app.nav.classes') }}</a>
                @if (auth()->user()->is_admin)
                    <a href="{{ route('admin') }}" @class(['active' => request()->routeIs('admin')])>{{ __('app.nav.admin') }}</a>
                @endif
            </nav>
        @endauth
        <div class="topbar-right">
            @include('partials.locale-switch')
            @auth
                <a href="{{ route('profile.edit') }}" class="user-chip" title="{{ __('app.nav.profile') }}">
                    @if (auth()->user()->avatar)
                        <img class="avatar" src="{{ auth()->user()->avatar }}" alt="" referrerpolicy="no-referrer">
                    @else
                        <span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                    @endif
                    {{ '@'.auth()->user()->username }}
                </a>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button class="link-button">{{ __('app.nav.logout') }}</button>
                </form>
            @endauth
        </div>
    </header>

    <main class="page">
        @include('partials.flash')
        @yield('content')
    </main>

    <footer class="footer muted small">{{ __('app.footer') }}</footer>
</body>
</html>
