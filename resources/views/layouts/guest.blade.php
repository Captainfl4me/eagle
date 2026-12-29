<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-locale="{{ config('app.locale') }}" data-currency="{{ config('app.currency') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name', 'Eagle Budget') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-background text-text antialiased">
    <a href="#main-content" class="skip-link">{{ __('common.skip_to_content') }}</a>
    <main id="main-content" class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center px-4 py-8 sm:px-6" tabindex="-1">
        <div class="mb-4 flex justify-end">
            @include('partials.locale-switcher', ['linkClass' => 'link text-sm', 'activeClass' => 'font-semibold underline'])
        </div>
        <a href="{{ url('/') }}" class="mb-8 flex items-center justify-center gap-3 rounded-lg font-semibold focus-visible:outline-focus">
            <img src="{{ asset('img/logo.svg') }}" alt="" class="h-11 w-11 rounded-lg bg-surface p-1">
            <span class="text-xl">{{ config('app.name', 'Eagle Budget') }}</span>
        </a>
        @include('partials.flash')
        @include('partials.errors')
        @yield('content')
    </main>
    @include('partials.footer')
    <script src="{{ asset('js/feedback.js') }}" defer></script>
</body>
</html>
