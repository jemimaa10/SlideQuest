@extends('layouts.guest')

@section('title', __('app.auth.reset_title'))

@section('content')
    <h1>{{ __('app.auth.reset_title') }}</h1>
    <form method="post" action="{{ route('password.update') }}" class="form" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field name="email" type="email" :label="__('app.auth.email')" :value="$email" autocomplete="email" required />
        <x-field name="password" type="password" :label="__('app.profile.new_password')" :hint="__('app.auth.password_rule')" autocomplete="new-password" required />
        <x-field name="password_confirmation" type="password" :label="__('app.auth.password_confirm')" autocomplete="new-password" required />
        <button class="button button-primary button-wide">{{ __('app.auth.reset_button') }}</button>
    </form>
@endsection
