@extends('layouts.app')

@section('title', 'Page not found')

@section('content')
    <div class="flex min-h-[60vh] flex-col items-center justify-center space-y-4 text-center">
        <h1 class="text-6xl font-bold">404</h1>
        <p class="text-muted">This page could not be found.</p>
        <a href="{{ url('/') }}" class="link">← Back to home</a>
    </div>
@endsection
