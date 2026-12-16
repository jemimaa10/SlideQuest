@extends('layouts.guest')

@section('title', __('app.auth.forgot_title'))

@section('content')
    <h1>{{ __('app.auth.forgot_title') }}</h1>
    <p class="muted">{{ __('app.auth.forgot_intro') }}</p>
    <form method="post" action="{{ route('password.email') }}" class="form" novalidate>
        @csrf
        <x-field name="email" type="email" :label="__('app.auth.email')" autocomplete="email" autofocus required />
        <button class="button button-primary button-wide">{{ __('app.auth.send_link') }}</button>
    </form>
    <p class="muted small center"><a href="{{ route('login') }}">&larr; {{ __('app.auth.login_link') }}</a></p>
@endsection
