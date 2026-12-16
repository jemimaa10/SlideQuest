@extends('layouts.app')

@section('title', __('app.classes.title'))

@section('content')
    <h1>{{ __('app.classes.title') }}</h1>
    <p class="muted">{{ __('app.classes.intro') }}</p>

    <div class="grid-2 align-start">
        <section class="card">
            <h2>🎓 {{ __('app.classes.new') }}</h2>
            <p class="muted small">{{ __('app.classes.new_hint') }}</p>
            <form method="post" action="{{ route('classes.store') }}" class="form">
                @csrf
                <x-field name="name" :label="__('app.classes.name')" :placeholder="__('app.classes.name_example')" required maxlength="80" />
                <button class="button button-primary">{{ __('app.classes.create') }}</button>
            </form>
        </section>
        <section class="card">
            <h2>🔑 {{ __('app.classes.join') }}</h2>
            <p class="muted small">{{ __('app.classes.join_hint') }}</p>
            <form method="post" action="{{ route('classes.join') }}" class="form">
                @csrf
                <x-field name="code" :label="__('app.classes.code')" required maxlength="12" autocomplete="off" class="code-input" />
                <button class="button button-primary">{{ __('app.classes.join_button') }}</button>
            </form>
        </section>
    </div>

    @if ($teaching->isNotEmpty())
        <section class="card">
            <h2>{{ __('app.classes.teaching') }}</h2>
            @foreach ($teaching as $classroom)
                <a class="mini-row link-row" href="{{ route('classes.show', $classroom) }}">
                    <span><strong>{{ $classroom->name }}</strong> <span class="code small">{{ $classroom->code }}</span></span>
                    <span class="small muted">{{ trans_choice('app.classes.count_students', $classroom->students_count, ['count' => $classroom->students_count]) }} · {{ trans_choice('app.classes.count_decks', $classroom->decks_count, ['count' => $classroom->decks_count]) }}</span>
                </a>
            @endforeach
        </section>
    @endif

    @if ($joined->isNotEmpty())
        <section class="card">
            <h2>{{ __('app.classes.joined_list') }}</h2>
            @foreach ($joined as $classroom)
                <a class="mini-row link-row" href="{{ route('classes.show', $classroom) }}">
                    <span><strong>{{ $classroom->name }}</strong> <span class="small muted">{{ $classroom->teacher->name }}</span></span>
                    <span class="small muted">{{ trans_choice('app.classes.count_decks', $classroom->decks_count, ['count' => $classroom->decks_count]) }}</span>
                </a>
            @endforeach
        </section>
    @endif
@endsection
