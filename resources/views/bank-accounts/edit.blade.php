<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'Laravel') }} - Rename Bank Account</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <link rel="stylesheet" href="{{ asset('css/ui.css') }}">
    </head>
    <body class="bg-background text-text flex min-h-screen flex-col">
    @include('partials.header')
        <div class="w-full max-w-md mx-auto px-4 py-8 space-y-8">
            <div class="flex justify-between items-start">
                <a href="{{ route('bank-accounts.index') }}" class="text-sm text-muted hover:text-text">← Bank accounts</a>
                <h1 class="text-2xl font-bold text-center flex-1 text-center">Rename Bank Account</h1>
            </div>

            <p class="text-sm text-muted text-center">“{{ $account->name }}” (woob: {{ $account->backend }} · account {{ $account->account_id }})</p>

            @if ($errors->any())
                <div class="p-3 text-sm bg-surface-alt text-text rounded border border-line">
                    <ul class="space-y-1 list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('bank-accounts.update', $account->id) }}" class="space-y-4" id="bank-account-form">
                @csrf
                @method('PATCH')

                <div>
                    <label for="name" class="block text-sm font-medium mb-2">Label</label>
                    <input type="text" name="name" id="name" value="{{ old('name', $account->name) }}" placeholder="e.g., Everyday checking" required maxlength="255"
                           class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent" />
                </div>

                <button type="submit" class="w-full bg-primary text-white py-2 px-4 rounded-lg hover:bg-secondary transition-colors clickable">Save</button>
            </form>
        </div>

        <script src="{{ asset('js/bank-accounts.js') }}" defer></script>
    </body>
</html>
