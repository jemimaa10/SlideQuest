@extends('layouts.app')

@section('title', __('app.nav.history'))

@section('content')
    <section class="welcome">
        <div>
            <h1>{{ __('app.history.title') }}</h1>
            <p class="muted">{{ __('app.history.intro') }}</p>
        </div>
    </section>

    <section class="card">
        @if ($plays->isEmpty())
            <p class="muted center">{{ __('app.history.empty') }}</p>
            <p class="center"><a class="button button-primary" href="{{ route('decks.index') }}">{{ __('app.history.go_play') }}</a></p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>{{ __('app.history.deck') }}</th>
                        <th>{{ __('app.history.finished') }}</th>
                        <th>{{ __('app.history.score') }}</th>
                        <th>{{ __('app.history.stars_label') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($plays as $play)
                        <tr>
                            <td>
                                <a href="{{ route('history.show', $play) }}"><strong>{{ $play->deck->title }}</strong></a>
                                <div class="small muted">{{ $play->mapName() }}@if ($play->practice) · <span class="badge badge-review">{{ __('app.practice.badge') }}</span>@endif</div>
                            </td>
                            <td class="muted">{{ $play->finished_at->translatedFormat('d M Y, H:i') }}</td>
                            <td>
                                <div class="score">
                                    <div class="bar"><span style="width: {{ $play->percent() }}%"></span></div>
                                    {{ $play->correct }}/{{ $play->total }}
                                </div>
                            </td>
                            <td><x-stars :count="$play->stars" size="sm" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $plays->links('partials.pagination') }}
        @endif
    </section>
@endsection
