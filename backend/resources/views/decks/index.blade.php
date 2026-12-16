@extends('layouts.app')

@section('title', __('app.nav.decks'))

@section('content')
    <section class="welcome">
        <h1>{{ __('app.decks.my_decks') }}</h1>
        <a href="{{ route('decks.create') }}" class="button button-primary">+ {{ __('app.decks.upload') }}</a>
    </section>

    <form method="get" action="{{ route('decks.index') }}" class="card filters">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('app.decks.search') }}">
        <select name="status">
            <option value="">{{ __('app.decks.all_statuses') }}</option>
            @foreach (\App\Models\Deck::STATUSES as $status)
                <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ __('app.status.'.$status) }}</option>
            @endforeach
        </select>
        <button class="button">{{ __('app.decks.filter') }}</button>
        @if (array_filter($filters))
            <a href="{{ route('decks.index') }}" class="small">{{ __('app.decks.clear') }}</a>
        @endif
    </form>

    <section class="card">
        @if ($decks->isEmpty())
            <p class="muted center">{{ array_filter($filters) ? __('app.decks.none_found') : __('app.decks.empty') }}</p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>{{ __('app.decks.title') }}</th>
                        <th>{{ __('app.decks.status') }}</th>
                        <th>{{ __('app.decks.items') }}</th>
                        <th>{{ __('app.decks.best') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($decks as $deck)
                        <tr>
                            <td>
                                <a href="{{ route('decks.show', $deck) }}"><strong>{{ $deck->title }}</strong></a>
                                <div class="small muted">{{ $deck->original_name }} · {{ $deck->created_at->diffForHumans() }}</div>
                            </td>
                            <td><x-status-badge :status="$deck->status" /></td>
                            <td>{{ count($deck->items()) }}</td>
                            <td>
                                @if ($deck->lastPlay)
                                    <x-stars :count="$deck->lastPlay->stars" size="sm" />
                                    <span class="small muted">{{ trans_choice('app.decks.times_played', $deck->finished_plays_count, ['count' => $deck->finished_plays_count]) }}</span>
                                @else
                                    <span class="small muted">–</span>
                                @endif
                            </td>
                            <td class="right">
                                @if ($deck->isPlayable())
                                    <a class="button button-small button-play" href="{{ route('plays.create', $deck) }}">▶ {{ __('app.play.play') }}</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $decks->links('partials.pagination') }}
        @endif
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
                    @if ($deck->isPlayable())
                        <a class="button button-small button-play" href="{{ route('plays.create', $deck) }}">▶ {{ __('app.play.play') }}</a>
                    @endif
                </div>
            @endforeach
        </section>
    @endif
@endsection
