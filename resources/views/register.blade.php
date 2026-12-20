@extends('layouts.guest')

@section('title', 'Register')

@section('content')
    <div>
        <a href="{{ url('/') }}" class="link text-sm">← Back to home</a>
        <h1 class="page-title mt-4 text-center">Register for {{ config('app.name', 'Eagle Budget') }}</h1>
    </div>

    <form method="POST" action="{{ route('register') }}" class="mt-8 space-y-5">
        @csrf
        <div>
            <label for="username" class="label">Username</label>
            <input type="text" name="username" id="username" value="{{ old('username') }}" required autofocus autocomplete="username" class="input" @if ($errors->has('username')) aria-describedby="username-error" @endif aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}">
            @include('partials.field-error', ['field' => 'username'])
        </div>
        <div>
            <label for="password" class="label">Password</label>
            <input type="password" name="password" id="password" required minlength="8" autocomplete="new-password" class="input" aria-describedby="password-hint @if ($errors->has('password')) password-error @endif" aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}">
            <p id="password-hint" class="help">Use at least 8 characters.</p>
            @include('partials.field-error', ['field' => 'password'])
        </div>
        <div>
            <label for="password_confirmation" class="label">Confirm password</label>
            <input type="password" name="password_confirmation" id="password_confirmation" required minlength="8" autocomplete="new-password" class="input">
        </div>
        <button type="submit" class="btn-primary w-full">Register</button>
    </form>

    <p class="mt-6 text-center text-sm text-muted">
        Already have an account?
        <a href="{{ route('login') }}" class="link">Log in</a>
    </p>
@endsection
