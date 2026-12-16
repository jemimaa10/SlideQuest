@extends('layouts.app')

@section('title', __('app.nav.profile'))

@section('content')
    <h1>{{ __('app.profile.title') }}</h1>
    <div class="grid-2 align-start">
        <section class="card">
            <h2>{{ __('app.profile.account') }}</h2>
            <form method="post" action="{{ route('profile.update') }}" class="form">
                @csrf @method('PUT')
                <x-field name="name" :label="__('app.auth.name')" :value="$user->name" required />
                <div class="grid-2">
                    <x-field name="username" :label="__('app.auth.username')" :value="$user->username" required />
                    <x-field name="email" type="email" :label="__('app.auth.email')" :value="$user->email" required />
                </div>
                <div class="grid-2">
                    <x-field name="institution" :label="__('app.profile.institution')" :value="$profile->institution" placeholder="BINUS University" />
                    <x-field name="major" :label="__('app.profile.major')" :value="$profile->major" placeholder="Computer Science" />
                </div>
                <x-field name="bio" type="textarea" :label="__('app.profile.bio')" :value="$profile->bio" />
                <label class="field">
                    <span class="field-label">{{ __('app.profile.locale') }}</span>
                    <select name="locale">
                        <option value="id" @selected(old('locale', $profile->locale) === 'id')>Bahasa Indonesia</option>
                        <option value="en" @selected(old('locale', $profile->locale) === 'en')>English</option>
                    </select>
                </label>
                <button class="button button-primary">{{ __('app.profile.save') }}</button>
            </form>
        </section>

        <section class="card">
            <h2>{{ $user->hasPassword() ? __('app.profile.password') : __('app.profile.set_password') }}</h2>
            @if ($user->google_id)
                <p class="muted small">{{ $user->hasPassword() ? __('app.profile.google_linked') : __('app.profile.google_only') }}</p>
            @endif
            <form method="post" action="{{ route('profile.password') }}" class="form">
                @csrf @method('PUT')
                @if ($user->hasPassword())
                    <x-field name="current_password" type="password" bag="password" :label="__('app.profile.current_password')" autocomplete="current-password" />
                @endif
                <x-field name="password" type="password" bag="password" :label="__('app.profile.new_password')" :hint="__('app.auth.password_rule')" autocomplete="new-password" />
                <x-field name="password_confirmation" type="password" bag="password" :label="__('app.auth.password_confirm')" autocomplete="new-password" />
                <button class="button">{{ __('app.profile.change_password') }}</button>
            </form>
            <p class="muted small">{{ __('app.profile.member_since', ['date' => $user->created_at->translatedFormat('d F Y')]) }}</p>
        </section>
    </div>

    <section class="card" id="badges">
        <h2>{{ __('app.badges.title') }}</h2>
        <p class="muted small">{{ __('app.badges.intro', ['count' => collect($badges)->where('earned', true)->count(), 'all' => count($badges)]) }}</p>
        @include('partials.badges')
    </section>
@endsection
