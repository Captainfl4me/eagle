<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'Laravel') }} - Add Bank Account</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <link rel="stylesheet" href="{{ asset('css/ui.css') }}">
    </head>
    <body class="bg-background text-text flex min-h-screen flex-col">
    @include('partials.header')
        <div class="w-full max-w-md mx-auto px-4 py-8 space-y-8">
            <div class="flex justify-between items-start">
                <a href="{{ route('profile') }}" class="text-sm text-muted hover:text-text">← Profile</a>
                <h1 class="text-2xl font-bold text-center flex-1 text-center">Add Bank Account</h1>
            </div>

            <p class="text-sm text-muted text-center">Connect a bank through <a href="https://woob.dev" class="text-primary hover:underline">woob</a> (open-source bank scraping). Credentials are stored encrypted and only used to sync this account.</p>

            @if ($errors->any())
                <div class="p-3 text-sm bg-surface-alt text-text rounded border border-line">
                    <ul class="space-y-1 list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('bank-accounts.store') }}" class="space-y-4" id="bank-account-form">
                @csrf

                {{--
                    The accounts take their labels from the woob accounts picked
                    below (JSON selection maintained by js/bank-accounts.js);
                    renamable later on the bank accounts page. Accounts without a
                    woob label are named after their id.
                --}}
                <input type="hidden" name="account_selection" id="account-selection" value="{{ old('account_selection') }}" />

                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label for="backend" class="block text-sm font-medium">woob backend (module)</label>
                        @if (!empty($modules))
                            <button type="button" id="backend-manual-toggle" class="text-xs text-primary hover:underline clickable">enter manually</button>
                        @endif
                    </div>
                    <div id="backend-field">
                        @if (!empty($modules))
                            <select name="backend" id="backend" required
                                    class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent">
                                <option value="" disabled @selected(old('backend') === null)>Select your bank's module…</option>
                                @foreach ($modules as $module)
                                    <option value="{{ $module['name'] }}" @selected(old('backend') === $module['name'])>{{ $module['name'] }}@if ($module['description']) — {{ $module['description'] }}@endif</option>
                                @endforeach
                            </select>
                        @else
                            <input type="text" name="backend" id="backend" value="{{ old('backend') }}" placeholder="e.g., cragr" required
                                   class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent" />
                        @endif
                    </div>
                    <p class="mt-1 text-xs text-muted">
                        @if (!empty($modules))
                            The woob modules installed on this server — pick your bank's one.
                        @else
                            Could not list the installed woob modules (is woob installed on the server?) — type the module name manually, e.g. cragr.
                        @endif
                    </p>
                </div>

                <div>
                    <label for="login" class="block text-sm font-medium mb-2">Login</label>
                    <input type="text" name="login" id="login" value="{{ old('login') }}" autocomplete="off"
                           class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent" />
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium mb-2">Password</label>
                    <input type="password" name="password" id="password" autocomplete="new-password"
                           class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent" />
                    <p class="mt-1 text-xs text-muted">Leave login/password empty to use the server's own woob config instead.</p>
                </div>

                <div>
                    <label for="sync_since" class="block text-sm font-medium mb-2">Import transactions since (optional)</label>
                    <input type="date" name="sync_since" id="sync_since" value="{{ old('sync_since') }}"
                           class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent" />
                    <p class="mt-1 text-xs text-muted">Leave empty to import the whole available history — operations older than this date are ignored on every sync.</p>
                </div>

                <details id="advanced-options">
                    <summary class="text-sm text-primary hover:underline select-none clickable">Advanced — extra module options</summary>
                    <div class="mt-2">
                        <label for="extra_options" class="block text-sm font-medium mb-2">Extra module options (optional)</label>
                        <textarea name="extra_options" id="extra_options" rows="2" placeholder="key=value per line"
                                  class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent">{{ old('extra_options') }}</textarea>
                        <p class="mt-1 text-xs text-muted">For modules needing more than login/password (e.g. <code>website=...</code>).</p>
                    </div>
                </details>

                <div>
                    <div class="flex items-end justify-between">
                        <label class="block text-sm font-medium mb-2">Accounts to import</label>
                        <button type="button" id="check-connection"
                            data-url="{{ route('bank-accounts.accounts') }}"
                            data-csrf="{{ csrf_token() }}"
                            class="px-3 py-1 rounded-lg border border-line bg-surface hover:bg-surface-alt text-sm clickable">Check connection</button>
                    </div>

                    <div id="accounts-area" data-manual-label="{{ old('account_id') }}">
                        <p class="text-xs text-muted">Click <strong>Check connection</strong> to verify the credentials and load your accounts as cards — tick the one(s) to import, or <button type="button" id="account-id-manual" class="text-primary hover:underline clickable">enter an id manually</button>.</p>
                    </div>
                    <p class="mt-1 text-xs text-muted" id="check-connection-hint"></p>
                </div>

                <p class="text-xs text-muted">Imported transactions arrive <strong>uncategorized</strong> — you categorize them into one of your budgets on the Transactions page.</p>

                <button type="submit" class="w-full bg-primary text-white py-2 px-4 rounded-lg hover:bg-secondary transition-colors clickable">Add bank account</button>
            </form>
        </div>

        <script src="{{ asset('js/bank-accounts.js') }}" defer></script>
    </body>
</html>
