@extends('layouts.app')

@section('title', __('app.maps.title'))

@section('content')
    <p><a href="{{ route('decks.show', $deck) }}">&larr; {{ $deck->title }}</a></p>
    <section class="welcome">
        <div>
            <h1>{{ __('app.maps.title') }}</h1>
            <p class="muted">{{ __('app.maps.intro', ['title' => $deck->title]) }}</p>
        </div>
    </section>

    <form method="post" action="{{ route('plays.store', $deck) }}">
        @csrf
        <div class="map-grid">
            @foreach ($maps as $id => $map)
                <label class="map-card">
                    <input type="radio" name="map" value="{{ $id }}" @checked(old('map', $chosen) === $id)>
                    <img src="{{ asset($map['image']) }}" alt="" loading="lazy">
                    <span class="map-body">
                        <strong>{{ __('app.maps.'.$id.'.name') }}</strong>
                        <span class="small muted">{{ __('app.maps.'.$id.'.description') }}</span>
                        <span class="map-tags">{{ __('app.maps.'.$id.'.tags') }}</span>
                    </span>
                </label>
            @endforeach
        </div>
        @error('map') <p class="field-error">{{ $message }}</p> @enderror
        <div class="actions">
            <a href="{{ route('decks.show', $deck) }}" class="button">{{ __('app.maps.back') }}</a>
            <button class="button button-play button-big">▶ {{ __('app.maps.start') }}</button>
        </div>
    </form>
@endsection
