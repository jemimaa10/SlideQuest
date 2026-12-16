@extends('layouts.app')

@section('title', $classroom->name)

@section('content')
    <p><a href="{{ route('classes.index') }}">&larr; {{ __('app.classes.title') }}</a></p>

    <section class="card play-banner">
        <div>
            <span class="badge badge-review">{{ __('app.classes.student_badge') }}</span>
            <h1>{{ $classroom->name }}</h1>
            <p class="muted small">{{ __('app.classes.by', ['name' => $classroom->teacher->name]) }}</p>
        </div>
    </section>

    <section class="card">
        <h2>📚 {{ __('app.classes.decks') }}</h2>
        <p class="muted small">{{ __('app.classes.student_hint') }}</p>
        @forelse ($classroom->decks as $deck)
            @php $play = $mine[$deck->id] ?? null; @endphp
            <div class="mini-row">
                <span>
                    <strong>{{ $deck->title }}</strong>
                    @if ($play)
                        <span class="small muted">· {{ __('app.classes.your_best', ['pct' => $play->percent()]) }}</span>
                        <x-stars :count="$play->stars" size="sm" />
                    @else
                        <span class="small muted">· {{ __('app.classes.not_played') }}</span>
                    @endif
                </span>
                @if ($deck->isPlayable())
                    <a class="button button-small button-play" href="{{ route('plays.create', $deck) }}">▶ {{ __('app.play.play_now') }}</a>
                @endif
            </div>
        @empty
            <p class="muted small">{{ __('app.classes.no_decks_yet') }}</p>
        @endforelse
    </section>

    <div class="row danger-zone">
        <form method="post" action="{{ route('classes.leave', $classroom) }}" onsubmit="return confirm(@js(__('app.classes.confirm_leave')))">
            @csrf
            <button class="button button-danger">{{ __('app.classes.leave') }}</button>
        </form>
    </div>
@endsection
