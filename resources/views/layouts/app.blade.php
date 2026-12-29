<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-locale="{{ config('app.locale') }}" data-currency="{{ config('app.currency') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name', 'Eagle Budget') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="flex min-h-screen flex-col bg-background text-text antialiased">
    <a href="#main-content" class="skip-link">{{ __('common.skip_to_content') }}</a>
    @include('partials.header')
    <main id="main-content" class="mx-auto w-full max-w-6xl flex-1 px-4 py-6 sm:px-6 sm:py-8 lg:px-8" tabindex="-1">
        @include('partials.flash')
        @include('partials.errors')
        @yield('content')
    </main>
    @include('partials.footer')
    <script src="{{ asset('js/confirm.js') }}" defer></script>
    <script src="{{ asset('js/feedback.js') }}" defer></script>
    @stack('scripts')
</body>
</html>
