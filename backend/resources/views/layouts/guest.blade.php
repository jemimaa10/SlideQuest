<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · SlideQuest</title>
    <link rel="stylesheet" href="{{ asset('css/slidequest.css') }}">
</head>
<body class="guest">
    <div class="guest-locale">@include('partials.locale-switch')</div>
    <main class="guest-wrap">
        <section class="guest-hero">
            <div class="brand big"><span class="brand-mark">SQ</span> SlideQuest</div>
            <p class="hero-line">{{ __('app.hero.line') }}</p>
            <ol class="hero-steps">
                <li>{{ __('app.hero.step1') }}</li>
                <li>{{ __('app.hero.step2') }}</li>
                <li>{{ __('app.hero.step3') }}</li>
            </ol>
            <img src="{{ asset('img/preview.png') }}" alt="" class="hero-shot" onerror="this.remove()">
        </section>
        <section class="card guest-card">
            @include('partials.flash')
            @yield('content')
        </section>
    </main>
</body>
</html>
