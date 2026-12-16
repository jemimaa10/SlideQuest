@extends('layouts.app')

@section('title', __('app.decks.upload'))

@section('content')
    <p><a href="{{ route('decks.index') }}">&larr; {{ __('app.decks.my_decks') }}</a></p>
    <section class="card narrow">
        <h1>{{ __('app.decks.upload') }}</h1>
        <p class="muted">{{ __('app.decks.upload_intro') }}</p>
        <form method="post" action="{{ route('decks.store') }}" enctype="multipart/form-data" class="form">
            @csrf
            <label class="dropzone">
                <input type="file" name="deck" accept=".pptx,.pdf" required>
                <span class="dropzone-title">{{ __('app.decks.choose_file') }}</span>
                <span class="small muted">{{ __('app.decks.file_rule', ['mb' => intdiv(config('slidequest.max_upload_kb'), 1024)]) }}</span>
            </label>
            @error('deck') <span class="field-error">{{ $message }}</span> @enderror
            <x-field name="title" :label="__('app.decks.title_optional')" placeholder="Struktur Data, Sesi 5: Stack dan Queue" />
            <button class="button button-primary button-wide">{{ __('app.decks.upload_button') }}</button>
        </form>
        <ol class="how small muted">
            <li>{{ __('app.decks.how1') }}</li>
            <li>{{ __('app.decks.how2') }}</li>
            <li>{{ __('app.decks.how3') }}</li>
        </ol>
    </section>
@endsection
