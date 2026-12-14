<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Decks') · SlideQuest</title>
    <link rel="stylesheet" href="{{ asset('css/slidequest.css') }}">
    @stack('head')
</head>
<body>
    <header class="topbar">
        <a href="{{ route('decks.index') }}" class="brand">SlideQuest</a>
        <span class="tagline">Lecture slides to game packs</span>
    </header>

    <main class="page">
        @if (session('status'))
            <p class="notice notice-ok">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="notice notice-bad">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
