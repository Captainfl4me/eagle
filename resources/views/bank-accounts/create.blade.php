<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'Laravel') }} - Add Bank Account</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-background text-text flex min-h-screen flex-col">
    @include('partials.header')
        <div class="w-full max-w-md mx-auto px-4 py-8 space-y-8">
            <div class="flex justify-between items-start">
                <a href="{{ route('bank-accounts.index') }}" class="text-sm text-muted hover:text-text">← Bank accounts</a>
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

                <div>
                    <label for="name" class="block text-sm font-medium mb-2">Label</label>
                    <input type="text" name="name" id="name" value="{{ old('name') }}" placeholder="e.g., Everyday checking" required
                           class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent" />
                </div>

                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label for="backend" class="block text-sm font-medium">woob backend (module)</label>
                        @if (!empty($modules))
                            <button type="button" id="backend-manual-toggle" class="text-xs text-primary hover:underline">enter manually</button>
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
                    <label for="extra_options" class="block text-sm font-medium mb-2">Extra module options (optional)</label>
                    <textarea name="extra_options" id="extra_options" rows="2" placeholder="key=value per line"
                              class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent">{{ old('extra_options') }}</textarea>
                </div>

                <div>
                    <div class="flex items-end gap-2">
                        <div class="flex-1">
                            <label for="account_id" class="block text-sm font-medium mb-2">Account id</label>
                            <input type="text" name="account_id" id="account_id" list="woob-accounts" value="{{ old('account_id') }}" placeholder="e.g., 73941722595" required
                                   class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent" />
                            <datalist id="woob-accounts"></datalist>
                        </div>
                        <button type="button" id="list-accounts" class="px-3 py-2 rounded-lg border border-line bg-surface hover:bg-surface-alt text-sm">List accounts</button>
                    </div>
                    <p class="mt-1 text-xs text-muted" id="list-accounts-hint">Pick your account from your bank's list, or type the id manually.</p>
                </div>

                <p class="text-xs text-muted">Imported transactions arrive <strong>uncategorized</strong> — you categorize them into one of your budgets on the Transactions page.</p>

                <button type="submit" class="w-full bg-primary text-white py-2 px-4 rounded-lg hover:bg-secondary transition-colors">Add bank account</button>
            </form>
        </div>

        <script>
            // "enter manually" swaps the backend dropdown for a free-text input.
            const backendToggle = document.getElementById('backend-manual-toggle');
            if (backendToggle) {
                backendToggle.addEventListener('click', () => {
                    const current = document.getElementById('backend').value;
                    document.getElementById('backend-field').innerHTML =
                        '<input type="text" name="backend" id="backend" required placeholder="e.g., cragr" class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent" />';
                    const input = document.getElementById('backend');
                    input.value = current;
                    input.focus();
                });
            }

            document.getElementById('list-accounts').addEventListener('click', async () => {
                const hint = document.getElementById('list-accounts-hint');
                const datalist = document.getElementById('woob-accounts');
                hint.textContent = 'Contacting your bank via woob…';
                try {
                    const res = await fetch('{{ route('bank-accounts.accounts') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        },
                        body: JSON.stringify({
                            backend: document.getElementById('backend').value,
                            login: document.getElementById('login').value,
                            password: document.getElementById('password').value,
                            extra_options: document.getElementById('extra_options').value,
                        }),
                    });
                    const data = await res.json();
                    if (!res.ok || data.error) {
                        hint.textContent = 'Could not list accounts: ' + (data.error || res.statusText);
                        return;
                    }
                    datalist.innerHTML = '';
                    for (const account of data.accounts) {
                        const option = document.createElement('option');
                        option.value = account.account_id || account.id || '';
                        option.label = [account.label, account.balance !== undefined ? account.balance + ' ' + (account.currency || '') : null]
                            .filter(Boolean).join(' — ');
                        datalist.appendChild(option);
                    }
                    hint.textContent = data.accounts.length
                        ? data.accounts.length + ' account(s) found — pick one or type the id manually.'
                        : 'No accounts returned by this backend — type the id manually.';
                } catch (e) {
                    hint.textContent = 'Could not list accounts: ' + e.message;
                }
            });
        </script>
    </body>
</html>
