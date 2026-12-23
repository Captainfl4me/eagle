@extends('layouts.guest')

@section('title', __('login.title'))

@section('content')
    <div>
        <a href="{{ url('/') }}" class="link text-sm">{{ __('common.actions.back_to_home') }}</a>
        <h1 class="page-title mt-4 text-center">{{ __('login.heading', ['app' => config('app.name', 'Eagle Budget')]) }}</h1>
    </div>

    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
        @csrf
        <div>
            <label for="username" class="label">{{ __('login.username') }}</label>
            <input type="text" name="username" id="username" value="{{ old('username') }}" required autofocus autocomplete="username" class="input" @if ($errors->has('username')) aria-describedby="username-error" @endif aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}">
            @include('partials.field-error', ['field' => 'username'])
        </div>
        <div>
            <label for="password" class="label">{{ __('login.password') }}</label>
            <input type="password" name="password" id="password" required autocomplete="current-password" class="input" @if ($errors->has('password')) aria-describedby="password-error" @endif aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}">
            @include('partials.field-error', ['field' => 'password'])
        </div>
        <button type="submit" class="btn-primary w-full">{{ __('login.submit') }}</button>
    </form>

    <p class="mt-6 text-center text-sm text-muted">
        {{ __('login.no_account') }}
        <a href="{{ route('register') }}" class="link">{{ __('login.register_link') }}</a>
    </p>
@endsection
