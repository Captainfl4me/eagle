@extends('layouts.guest')

@section('title', __('register.title'))

@section('content')
    <div>
        <a href="{{ url('/') }}" class="link text-sm">{{ __('common.actions.back_to_home') }}</a>
        <h1 class="page-title mt-4 text-center">{{ __('register.heading', ['app' => config('app.name', 'Eagle Budget')]) }}</h1>
    </div>

    <form method="POST" action="{{ route('register') }}" class="mt-8 space-y-5">
        @csrf
        <div>
            <label for="username" class="label">{{ __('register.username') }}</label>
            <input type="text" name="username" id="username" value="{{ old('username') }}" required autofocus autocomplete="username" class="input" @if ($errors->has('username')) aria-describedby="username-error" @endif aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}">
            @include('partials.field-error', ['field' => 'username'])
        </div>
        <div>
            <label for="password" class="label">{{ __('register.password') }}</label>
            <input type="password" name="password" id="password" required minlength="8" autocomplete="new-password" class="input" aria-describedby="password-hint @if ($errors->has('password')) password-error @endif" aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}">
            <p id="password-hint" class="help">{{ __('register.password_hint') }}</p>
            @include('partials.field-error', ['field' => 'password'])
        </div>
        <div>
            <label for="password_confirmation" class="label">{{ __('register.confirm_password') }}</label>
            <input type="password" name="password_confirmation" id="password_confirmation" required minlength="8" autocomplete="new-password" class="input">
        </div>
        <button type="submit" class="btn-primary w-full">{{ __('register.submit') }}</button>
    </form>

    <p class="mt-6 text-center text-sm text-muted">
        {{ __('register.already_registered') }}
        <a href="{{ route('login') }}" class="link">{{ __('register.login_link') }}</a>
    </p>
@endsection
