@extends('layouts.app')

@section('title', 'Add bank account')

@section('content')
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('profile') }}" class="link text-sm">← Profile</a>
        <div class="page-header mt-4">
            <div>
                <h1 class="page-title">Add Bank Account</h1>
                <p class="help">Connect a bank through <a href="https://woob.dev" class="link">woob</a>. Credentials are stored encrypted and only used to sync this account.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('bank-accounts.store') }}" class="card space-y-6" id="bank-account-form">
            @csrf
            <input type="hidden" name="account_selection" id="account-selection" value="{{ old('account_selection') }}">

            <section aria-labelledby="bank-connection-title" class="space-y-5">
                <h2 id="bank-connection-title" class="text-lg font-semibold">1. Connect to your bank</h2>
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label for="backend" class="label">woob backend (module)</label>
                        @if (!empty($modules))
                            <button type="button" id="backend-manual-toggle" class="link text-sm">enter manually</button>
                        @endif
                    </div>
                    <div id="backend-field">
                        @if (!empty($modules))
                            <select name="backend" id="backend" required class="input">
                                <option value="" disabled @selected(old('backend') === null)>Select your bank's module…</option>
                                @foreach ($modules as $module)
                                    <option value="{{ $module['name'] }}" @selected(old('backend') === $module['name'])>{{ $module['name'] }}@if ($module['description']) — {{ $module['description'] }}@endif</option>
                                @endforeach
                            </select>
                        @else
                            <input type="text" name="backend" id="backend" value="{{ old('backend') }}" placeholder="e.g., cragr" required class="input">
                        @endif
                    </div>
                    <p class="help">
                        @if (!empty($modules))
                            Choose from the woob modules installed on this server.
                        @else
                            The installed woob modules could not be listed. Type the module name manually, e.g. cragr.
                        @endif
                    </p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="login" class="label">Login</label>
                        <input type="text" name="login" id="login" value="{{ old('login') }}" autocomplete="off" class="input">
                    </div>
                    <div>
                        <label for="password" class="label">Password</label>
                        <input type="password" name="password" id="password" autocomplete="new-password" class="input">
                    </div>
                </div>
                <p class="help">Leave login and password empty to use the server's own woob configuration.</p>
                <div>
                    <label for="sync_since" class="label">Import transactions since (optional)</label>
                    <input type="date" name="sync_since" id="sync_since" value="{{ old('sync_since') }}" class="input">
                    <p class="help">Leave empty to import the whole available history. Older operations are ignored on every sync.</p>
                </div>
                <details id="advanced-options">
                    <summary class="link disclosure-summary text-sm">Advanced — extra module options</summary>
                    <div class="mt-2">
                        <label for="extra_options" class="label">Extra module options (optional)</label>
                        <textarea name="extra_options" id="extra_options" rows="3" placeholder="key=value per line" class="input">{{ old('extra_options') }}</textarea>
                        <p class="help">For modules needing more than login/password, e.g. <code>website=...</code>.</p>
                    </div>
                </details>
            </section>

            <section aria-labelledby="account-selection-title" class="border-t border-line pt-6">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 id="account-selection-title" class="text-lg font-semibold">2. Choose accounts to import</h2>
                        <p class="help">Verify the connection to load your accounts.</p>
                    </div>
                    <button type="button" id="check-connection" data-url="{{ route('bank-accounts.accounts') }}" data-csrf="{{ csrf_token() }}" class="btn-secondary">Check connection</button>
                </div>
                <div id="accounts-area" data-manual-label="{{ old('account_id') }}" class="mt-4">
                    <p class="text-sm text-muted">Click <strong>Check connection</strong> to verify the credentials and load your accounts as cards, or <button type="button" id="account-id-manual" class="link">enter an id manually</button>.</p>
                </div>
                <p class="help" id="check-connection-hint" role="status" aria-live="polite"></p>
            </section>

            <div class="border-t border-line pt-5">
                <p class="help">Imported transactions arrive <strong>uncategorized</strong>. You can categorize them into a budget on the Transactions page.</p>
                <div class="mt-5 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <a href="{{ route('profile') }}" class="btn-secondary">Cancel</a>
                    <button type="submit" class="btn-primary">Add bank account</button>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('head')
    <link rel="stylesheet" href="{{ asset('css/ui.css') }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/bank-accounts.js') }}" defer></script>
@endpush
