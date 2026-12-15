@extends('layouts.app')

@section('title', __('app.play.playing', ['title' => $play->deck->title]))

@section('body_class', 'playing')

@section('content')
    <div class="row between play-head">
        <div>
            <a href="{{ route('decks.show', $play->deck) }}">&larr; {{ $play->deck->title }}</a>
            <p class="muted small">{{ __('app.play.how') }}</p>
        </div>
        <a id="result-link" class="button button-play hidden" href="{{ route('history.show', $play) }}">{{ __('app.play.see_result') }} &rarr;</a>
    </div>

    @if ($gameBuilt)
        <div class="game-frame">
            <iframe id="game" src="{{ $gameUrl }}" title="SlideQuest" allow="autoplay; fullscreen"></iframe>
        </div>
        <p class="muted small center">{{ __('app.play.controls') }}</p>
    @else
        <section class="card center">
            <h2>{{ __('app.play.not_built') }}</h2>
            <p class="muted">{!! __('app.play.not_built_hint', ['cmd' => '<code>tools\\export_web.cmd</code>']) !!}</p>
        </section>
    @endif

    <script>
        // The game tells this page when the result is saved (see scripts/main.gd, _report_result).
        window.addEventListener('message', function (event) {
            if (event.origin !== window.location.origin || !event.data || event.data.type !== 'slidequest:finished') return;
            const link = document.getElementById('result-link');
            if (event.data.history_url) link.href = event.data.history_url;
            link.classList.remove('hidden');
        });
    </script>
@endsection
