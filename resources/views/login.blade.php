@extends('layouts.guest')

@section('title', 'Log in')

@section('content')
    <div>
        <a href="{{ url('/') }}" class="link text-sm">← Back to home</a>
        <h1 class="page-title mt-4 text-center">Log in to {{ config('app.name', 'Eagle Budget') }}</h1>
    </div>

    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
        @csrf
        <div>
            <label for="username" class="label">Username</label>
            <input type="text" name="username" id="username" value="{{ old('username') }}" required autofocus autocomplete="username" class="input" @if ($errors->has('username')) aria-describedby="username-error" @endif aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}">
            @include('partials.field-error', ['field' => 'username'])
        </div>
        <div>
            <label for="password" class="label">Password</label>
            <input type="password" name="password" id="password" required autocomplete="current-password" class="input" @if ($errors->has('password')) aria-describedby="password-error" @endif aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}">
            @include('partials.field-error', ['field' => 'password'])
        </div>
        <button type="submit" class="btn-primary w-full">Sign in</button>
    </form>

    <p class="mt-6 text-center text-sm text-muted">
        Don't have an account?
        <a href="{{ route('register') }}" class="link">Register here</a>
    </p>
@endsection
