@extends('layouts.app')

@section('title', __('app.nav.dashboard'))

@section('content')
    <section class="welcome">
        <div>
            <h1>{{ __('app.dashboard.hello', ['name' => auth()->user()->name]) }}</h1>
            <p class="muted">{{ __('app.dashboard.intro') }}</p>
        </div>
        <a href="{{ route('decks.create') }}" class="button button-primary">+ {{ __('app.decks.upload') }}</a>
    </section>

    @include('partials.resume')

    <section class="stats">
        <x-stat :label="__('app.dashboard.decks')" :value="$stats['decks']" />
        <x-stat :label="__('app.dashboard.plays')" :value="$stats['plays']" />
        <x-stat :label="__('app.dashboard.average')" :value="$stats['average'].'%'" />
        <x-stat :label="__('app.dashboard.stars')" :value="$stats['stars'].' ★'" />
    </section>

    @if ($shared->isNotEmpty())
        <section class="card">
            <h2>{{ __('app.share.shared_with_me') }}</h2>
            @foreach ($shared as $deck)
                <div class="mini-row">
                    <div>
                        <a href="{{ route('decks.show', $deck) }}"><strong>{{ $deck->title }}</strong></a>
                        <div class="small muted">{{ __('app.share.from', ['name' => $deck->user->name]) }}</div>
                    </div>
                    <a class="button button-small button-play" href="{{ route('plays.create', $deck) }}">▶ {{ __('app.play.play') }}</a>
                </div>
            @endforeach
        </section>
    @endif

    <div class="grid-2">
        <section class="card">
            <div class="row between"><h2>{{ __('app.dashboard.latest_decks') }}</h2><a class="small" href="{{ route('decks.index') }}">{{ __('app.see_all') }}</a></div>
            @forelse ($decks as $deck)
                <div class="mini-row">
                    <div>
                        <a href="{{ route('decks.show', $deck) }}"><strong>{{ $deck->title }}</strong></a>
                        <div class="small muted">{{ $deck->created_at->diffForHumans() }}</div>
                    </div>
                    @if ($deck->isPlayable())
                        <a class="button button-small button-play" href="{{ route('plays.create', $deck) }}">▶ {{ __('app.play.play') }}</a>
                    @else
                        <x-status-badge :status="$deck->status" />
                    @endif
                </div>
            @empty
                <p class="muted">{{ __('app.decks.empty') }}</p>
            @endforelse
        </section>

        <section class="card">
            <div class="row between"><h2>{{ __('app.dashboard.latest_plays') }}</h2><a class="small" href="{{ route('history.index') }}">{{ __('app.see_all') }}</a></div>
            @forelse ($plays as $play)
                <a class="mini-row link-row" href="{{ route('history.show', $play) }}">
                    <div>
                        <strong>{{ $play->deck->title }}</strong>
                        <div class="small muted">{{ $play->finished_at->diffForHumans() }} · {{ $play->correct }}/{{ $play->total }}</div>
                    </div>
                    <x-stars :count="$play->stars" />
                </a>
            @empty
                <p class="muted">{{ __('app.history.empty') }}</p>
            @endforelse
        </section>
    </div>
@endsection
