@extends('layouts.guest')

@section('title', __('app.auth.login_title'))

@section('content')
    <h1>{{ __('app.auth.login_title') }}</h1>
    <p class="muted">{{ __('app.auth.login_intro') }}</p>
    @include('partials.google-button')
    <form method="post" action="{{ route('login.store') }}" class="form" novalidate>
        @csrf
        <x-field name="login" :label="__('app.auth.login_field')" autocomplete="username" autofocus required />
        <x-field name="password" type="password" :label="__('app.auth.password')" autocomplete="current-password" required />
        <div class="row between">
            <label class="check">
                <input type="checkbox" name="remember" value="1" @checked(old('remember'))> {{ __('app.auth.remember') }}
            </label>
            <a class="small" href="{{ route('password.request') }}">{{ __('app.auth.forgot_link') }}</a>
        </div>
        <button class="button button-primary button-wide">{{ __('app.auth.login_button') }}</button>
    </form>
    <p class="muted small center">{{ __('app.auth.no_account') }} <a href="{{ route('register') }}">{{ __('app.auth.register_link') }}</a></p>
@endsection
