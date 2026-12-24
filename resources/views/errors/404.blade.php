@extends('layouts.app')

@section('title', __('errors.404.title'))

@section('content')
    <div class="flex min-h-[60vh] flex-col items-center justify-center space-y-4 text-center">
        <h1 class="text-6xl font-bold">404</h1>
        <p class="text-muted">{{ __('errors.404.text') }}</p>
        <a href="{{ url('/') }}" class="link">{{ __('common.actions.back_to_home') }}</a>
    </div>
@endsection
