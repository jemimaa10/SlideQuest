@extends('layouts.app')

@section('title', $deck->title)

@section('content')
    <p><a href="{{ route('dashboard') }}">&larr; {{ __('app.nav.dashboard') }}</a></p>

    <section class="card play-banner">
        <div>
            <span class="badge badge-ready">{{ __('app.share.shared_badge') }}</span>
            <h1>{{ $deck->title }}</h1>
            <p class="muted small">{{ __('app.share.by', ['name' => $deck->user->name, 'count' => count($deck->items())]) }}</p>
        </div>
        @if ($deck->isPlayable())
            <a class="button button-play button-big" href="{{ route('plays.create', $deck) }}">▶ {{ __('app.play.play_now') }}</a>
        @endif
    </section>

    @include('partials.resume')

    <div class="grid-2 align-start">
        @include('partials.leaderboard')
        <section class="card">
            <h2>{{ __('app.decks.recent_plays') }}</h2>
            @forelse ($deck->plays as $play)
                <a class="mini-row link-row" href="{{ route('history.show', $play) }}">
                    <span>{{ $play->finished_at->translatedFormat('d M Y, H:i') }}</span>
                    <span>{{ $play->correct }}/{{ $play->total }} <x-stars :count="$play->stars" size="sm" /></span>
                </a>
            @empty
                <p class="muted small">{{ __('app.history.empty') }}</p>
            @endforelse
        </section>
    </div>

    @if ($deck->members->contains('id', auth()->id()))
    <div class="row danger-zone">
        <form method="post" action="{{ route('decks.leave', $deck) }}" onsubmit="return confirm(@js(__('app.share.confirm_leave')))">
            @csrf
            <button class="button button-danger">{{ __('app.share.leave') }}</button>
        </form>
    </div>
    @endif
@endsection
