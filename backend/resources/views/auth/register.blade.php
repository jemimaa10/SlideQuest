@extends('layouts.guest')

@section('title', __('app.auth.register_title'))

@section('content')
    <h1>{{ __('app.auth.register_title') }}</h1>
    @include('partials.google-button')
    <form method="post" action="{{ route('register.store') }}" class="form" novalidate>
        @csrf
        <x-field name="name" :label="__('app.auth.name')" autocomplete="name" autofocus required />
        <x-field name="username" :label="__('app.auth.username')" :hint="__('app.auth.username_rule')" autocomplete="username" required />
        <x-field name="email" type="email" :label="__('app.auth.email')" autocomplete="email" required />
        <div class="grid-2">
            <x-field name="password" type="password" :label="__('app.auth.password')" :hint="__('app.auth.password_rule')" autocomplete="new-password" required />
            <x-field name="password_confirmation" type="password" :label="__('app.auth.password_confirm')" autocomplete="new-password" required />
        </div>
        <button class="button button-primary button-wide">{{ __('app.auth.register_button') }}</button>
    </form>
    <p class="muted small center">{{ __('app.auth.have_account') }} <a href="{{ route('login') }}">{{ __('app.auth.login_link') }}</a></p>
@endsection
