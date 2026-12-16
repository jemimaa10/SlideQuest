@extends('layouts.app')

@section('title', __('app.play.playing', ['title' => $play->deck->title]))

@section('body_class', 'playing')

@section('content')
    <div class="row between play-head">
        <div>
            <a href="{{ route('decks.show', $play->deck) }}">&larr; {{ $play->deck->title }}</a>
            <p class="muted small">{{ __('app.play.how') }}</p>
        </div>
        <div class="row play-actions">
            @if ($gameBuilt)
                <button type="button" class="button" data-fullscreen>&#x26F6; {{ __('app.play.fullscreen') }}</button>
            @endif
            <a id="result-link" class="button button-play hidden" href="{{ route('history.show', $play) }}">{{ __('app.play.see_result') }} &rarr;</a>
        </div>
    </div>

    @if ($gameBuilt)
        <div class="game-frame" id="game-frame">
            <iframe id="game" src="{{ $gameUrl }}" title="SlideQuest" allow="autoplay; fullscreen"></iframe>
            {{-- shown until the game says it is ready (scripts/main.gd, _tell_page) --}}
            <div class="game-loading" id="game-loading">
                <strong class="game-loading-title">SlideQuest</strong>
                <div class="loading-bar"><span></span></div>
                <p class="small">{{ __('app.play.loading') }}</p>
                @if ($tips !== [])
                    <div class="loading-tip">
                        <span class="small">💡 {{ __('app.play.did_you_know') }}</span>
                        <p id="loading-tip">{{ $tips[0] }}</p>
                    </div>
                @endif
            </div>
            <button type="button" class="exit-full" data-fullscreen-exit>&times; {{ __('app.play.exit_fullscreen') }}</button>
            {{-- phones held upright: the game needs landscape --}}
            <div class="rotate-hint">
                <div class="rotate-phone" aria-hidden="true"></div>
                <strong>{{ __('app.play.rotate') }}</strong>
                <p>{{ __('app.play.rotate_hint') }}</p>
                <button type="button" class="button button-play" data-fullscreen>&#x26F6; {{ __('app.play.fullscreen') }}</button>
            </div>
        </div>
        <p class="muted small center only-mouse">{{ __('app.play.controls') }}</p>
        <p class="muted small center only-touch">{{ __('app.play.controls_touch') }}</p>
    @else
        <section class="card center">
            <h2>{{ __('app.play.not_built') }}</h2>
            <p class="muted">{!! __('app.play.not_built_hint', ['cmd' => '<code>tools\\export_web.cmd</code>']) !!}</p>
        </section>
    @endif

    <script>
        // The game tells this page when the result is saved (see scripts/main.gd, _report_result).
        window.addEventListener('message', function (event) {
            if (event.origin !== window.location.origin || !event.data) return;
            if (event.data.type === 'slidequest:ready') {
                hideLoading();
                return;
            }
            if (event.data.type !== 'slidequest:finished') return;
            const link = document.getElementById('result-link');
            if (event.data.history_url) link.href = event.data.history_url;
            link.classList.remove('hidden');
        });

        // The loading cover: a new fact from the slides every few seconds until the game is ready.
        const loading = document.getElementById('game-loading');
        const tips = @json($tips);
        let tipIndex = 0;
        const tipTimer = tips.length > 1 ? setInterval(function () {
            tipIndex = (tipIndex + 1) % tips.length;
            document.getElementById('loading-tip').textContent = tips[tipIndex];
        }, 4500) : null;
        function hideLoading() {
            if (!loading) return;
            loading.classList.add('done');
            clearInterval(tipTimer);
        }
        // never keep the game covered for good, whatever happens
        setTimeout(hideLoading, 45000);

        // Full screen. Phones and tablets get the game alone on the screen, turned to landscape where the
        // browser allows it. iPhone Safari cannot make a page element full screen, so there the frame just
        // covers the whole page instead.
        (function () {
            const frame = document.getElementById('game-frame');
            if (!frame) return;
            const game = document.getElementById('game');
            const realFull = () => document.fullscreenElement || document.webkitFullscreenElement;

            function setFull(on) {
                frame.classList.toggle('is-full', on);
                document.body.classList.toggle('game-full', on);
                game.focus();
            }

            async function enter() {
                const request = frame.requestFullscreen || frame.webkitRequestFullscreen;
                if (request) {
                    try {
                        await request.call(frame);
                    } catch (e) {
                        setFull(true);
                        return;
                    }
                    setFull(true);
                    try { await screen.orientation.lock('landscape'); } catch (e) { /* not every browser allows it */ }
                } else {
                    setFull(true);
                }
            }

            function exit() {
                if (realFull()) {
                    (document.exitFullscreen || document.webkitExitFullscreen).call(document);
                }
                setFull(false);
            }

            const sync = () => { if (!realFull()) setFull(false); };
            document.addEventListener('fullscreenchange', sync);
            document.addEventListener('webkitfullscreenchange', sync);
            document.querySelectorAll('[data-fullscreen]').forEach((b) => b.addEventListener('click', enter));
            document.querySelector('[data-fullscreen-exit]').addEventListener('click', exit);
        })();
    </script>
@endsection
