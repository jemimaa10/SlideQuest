@extends('layouts.app')

@section('title', $play->deck->title)

@php
    $modeNames = ['mcq' => 'Quick Quiz', 'term_match' => 'Term Match', 'order_up' => 'Order Up', 'sort' => 'Sort It Out', 'boss' => 'Boss Fight'];
@endphp

@section('content')
    <p><a href="{{ route('history.index') }}">&larr; {{ __('app.nav.history') }}</a></p>

    <section class="card result-hero">
        <x-stars :count="$play->stars" size="lg" />
        @if ($play->practice)
            <p><span class="badge badge-review">{{ __('app.practice.badge') }}</span></p>
        @endif
        <h1>{{ $play->deck->title }}</h1>
        <p class="big-score">{{ $play->correct }} / {{ $play->total }} <span class="muted">({{ $play->percent() }}%)</span></p>
        <p class="muted small">{{ __('app.history.played_on', ['date' => $play->finished_at->translatedFormat('l, d F Y H:i')]) }} · {{ $play->mapName() }}</p>
        <div class="row center-row">
            <form method="post" action="{{ route('plays.store', $play->deck) }}">
                @csrf
                <input type="hidden" name="map" value="{{ $play->map }}">
                <button class="button button-play">↻ {{ __('app.history.play_again') }}</button>
            </form>
            <a class="button" href="{{ route('plays.create', $play->deck) }}">{{ __('app.history.other_map') }}</a>
            <a class="button" href="{{ route('decks.show', $play->deck) }}">{{ __('app.history.open_deck') }}</a>
        </div>
    </section>

    @if ($newBadges !== [])
        <section class="card new-badges">
            <h2>🎉 {{ trans_choice('app.badges.new', count($newBadges)) }}</h2>
            @include('partials.badges', ['badges' => $newBadges])
            <p class="small"><a href="{{ route('profile.edit') }}#badges">{{ __('app.badges.title') }} &rarr;</a></p>
        </section>
    @endif

    @php $misses = $play->misses(); @endphp
    @if ($misses !== [])
        <section class="card practice-card">
            <div class="row between">
                <div>
                    <h2>{{ __('app.practice.title') }}</h2>
                    <p class="muted small">{{ __('app.practice.intro', ['slides' => implode(', ', $play->missedSlides())]) }}</p>
                </div>
                <form method="post" action="{{ route('plays.practice', $play) }}">
                    @csrf
                    <button class="button button-play">🎯 {{ __('app.practice.start') }}</button>
                </form>
            </div>
            <ul class="misses">
                @foreach (array_slice($misses, 0, 12) as $miss)
                    <li>{{ $miss['text'] }} <span class="muted small">· {{ __('app.practice.slide', ['n' => $miss['slide']]) }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="card">
        <h2>{{ __('app.history.per_computer') }}</h2>
        <table class="list">
            <thead>
                <tr><th>{{ __('app.history.room') }}</th><th>{{ __('app.history.mode') }}</th><th>{{ __('app.history.score') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($play->results ?? [] as $row)
                    @php
                        // older rows were saved before correct <= total was checked
                        $rowTotal = max(0, (int) $row['total']);
                        $rowCorrect = min(max(0, (int) $row['correct']), $rowTotal);
                        $pct = $rowTotal > 0 ? round($rowCorrect / $rowTotal * 100) : 0;
                    @endphp
                    <tr>
                        <td>{{ $row['room'] }}</td>
                        <td>{{ $modeNames[$row['mode']] ?? $row['mode'] }}</td>
                        <td>
                            <div class="score">
                                <div class="bar"><span style="width: {{ $pct }}%"></span></div>
                                {{ $rowCorrect }}/{{ $rowTotal }}
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="muted">{{ __('app.history.no_details') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <div class="row danger-zone">
        <form method="post" action="{{ route('history.destroy', $play) }}" onsubmit="return confirm(@js(__('app.history.confirm_delete')))">
            @csrf @method('DELETE')
            <button class="button button-danger">{{ __('app.history.delete') }}</button>
        </form>
    </div>
@endsection
