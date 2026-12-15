<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'Laravel') }} - Bank Accounts</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-background text-text flex min-h-screen flex-col">
    @include('partials.header')
        <div class="w-full max-w-2xl mx-auto px-4 py-8 space-y-8">
            <div class="flex justify-between items-start">
                <a href="{{ url('/') }}" class="text-sm text-muted hover:text-text">← Back to Home</a>
                <h1 class="text-2xl font-bold text-center flex-1 text-center">Bank Accounts</h1>
                <a href="{{ route('bank-accounts.create') }}" class="inline-block px-4 py-2 bg-primary hover:bg-secondary text-white rounded transition-colors">Add bank</a>
            </div>

            @if (session('status'))
                <div class="p-3 text-sm bg-surface-alt text-text rounded border border-line">{{ session('status') }}</div>
            @endif

            @if ($errors->any())
                <div class="p-3 text-sm bg-surface-alt text-text rounded border border-line">
                    <ul class="space-y-1 list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($accounts->isEmpty())
                <p class="text-center text-muted">No bank accounts yet. <a href="{{ route('bank-accounts.create') }}" class="text-primary hover:underline">Add one</a> to sync transactions automatically, or keep adding <a href="{{ route('transactions.index') }}" class="text-primary hover:underline">manual transactions</a>.</p>
            @else
                <ul class="space-y-4">
                    @foreach ($accounts as $account)
                        <li class="p-4 border border-line rounded-lg bg-surface space-y-2">
                            <div class="flex flex-wrap justify-between items-center gap-2">
                                <div class="min-w-0">
                                    <p class="font-medium">{{ $account->name }}</p>
                                    <p class="text-sm text-muted">
                                        woob: {{ $account->backend }} · account {{ $account->account_id }}
                                    </p>
                                    <p class="text-sm text-muted">
                                        {{ $account->last_synced_at ? 'Last synced '.$account->last_synced_at->format('M j, Y H:i') : 'Never synced' }}
                                    </p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <a href="{{ route('bank-accounts.edit', $account->id) }}" class="inline-block px-2 py-1 select-none text-sm text-primary hover:underline">Rename</a>
                                    <form method="POST" action="{{ route('bank-accounts.sync', $account->id) }}">
                                        @csrf
                                        <button type="submit" class="inline-block px-3 py-1 rounded-md bg-primary text-white text-sm font-medium hover:opacity-90">Sync now</button>
                                    </form>
                                    <form method="POST" action="{{ route('bank-accounts.destroy', $account->id) }}" data-confirm="Remove this bank account? Synced transactions are kept.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-block px-2 py-1 select-none text-sm text-red-600 dark:text-red-400 hover:underline">Remove</button>
                                    </form>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </body>
</html>
