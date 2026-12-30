@extends('layouts.app')

@section('title', __('profile.title'))

@section('content')
    <div class="page-header">
        <div class="flex items-center gap-4">
            <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-surface-alt text-xl font-bold text-text" aria-hidden="true">{{ strtoupper(substr(Auth::user()->username, 0, 1)) }}</div>
            <div>
                <h1 class="page-title">{{ __('profile.title') }}</h1>
                <p class="help">{{ Auth::user()->username }}</p>
            </div>
        </div>
    </div>

    <div class="grid items-start gap-6 lg:grid-cols-2">
        <section aria-labelledby="account-settings-title" class="card">
            <h2 id="account-settings-title" class="text-xl font-semibold">{{ __('profile.account.title') }}</h2>
            <p class="help">{{ __('profile.account.help') }}</p>
            <form method="POST" action="{{ route('profile.password') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label for="current_password" class="label">{{ __('profile.account.current_password') }}</label>
                    <input type="password" name="current_password" id="current_password" required autocomplete="current-password" class="input" @if ($errors->has('current_password')) aria-describedby="current_password-error" @endif aria-invalid="{{ $errors->has('current_password') ? 'true' : 'false' }}">
                    @include('partials.field-error', ['field' => 'current_password'])
                </div>
                <div>
                    <label for="new_password" class="label">{{ __('profile.account.new_password') }}</label>
                    <input type="password" name="new_password" id="new_password" required minlength="8" autocomplete="new-password" class="input" @if ($errors->has('new_password')) aria-describedby="new_password-error" @endif aria-invalid="{{ $errors->has('new_password') ? 'true' : 'false' }}">
                    @include('partials.field-error', ['field' => 'new_password'])
                </div>
                <div>
                    <label for="new_password_confirmation" class="label">{{ __('profile.account.confirm_password') }}</label>
                    <input type="password" name="new_password_confirmation" id="new_password_confirmation" required minlength="8" autocomplete="new-password" class="input">
                </div>
                <button type="submit" class="btn-primary w-full">{{ __('profile.account.update') }}</button>
            </form>
            <form method="POST" action="{{ route('logout') }}" class="mt-4 border-t border-line pt-4">
                @csrf
                <button type="submit" class="btn-secondary w-full">{{ __('profile.account.logout') }}</button>
            </form>
        </section>

        <section aria-labelledby="bank-accounts-title" class="card">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="bank-accounts-title" class="text-xl font-semibold">{{ __('profile.bank_accounts.title') }}</h2>
                    <p class="help">{{ __('profile.bank_accounts.help') }}</p>
                </div>
                <a href="{{ route('bank-accounts.create') }}" class="btn-primary">{{ __('profile.bank_accounts.add') }}</a>
            </div>

            <div id="bank-accounts-list" data-status-url="{{ route('bank-accounts.statuses') }}"
                data-i18n-sync-stale="{{ __('profile.bank_accounts.sync_stale') }}"
                data-i18n-queued="{{ __('profile.bank_accounts.queued') }}"
                data-i18n-syncing="{{ __('profile.bank_accounts.syncing') }}"
                data-i18n-synced="{{ __('profile.bank_accounts.synced') }}"
                data-i18n-sync-failed="{{ __('profile.bank_accounts.sync_failed') }}"
                data-i18n-never-synced="{{ __('profile.bank_accounts.never_synced') }}"
                class="mt-6 space-y-3">
                @forelse ($bankAccounts as $account)
                    <article class="rounded-lg border border-line p-4" data-account="{{ $account->id }}">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <h3 class="break-words font-medium">{{ $account->name }}</h3>
                                <p class="text-sm text-muted">woob: {{ $account->backend }} · {{ $account->account_id }}</p>
                                <div data-sync-for="{{ $account->id }}" aria-live="polite" @if (in_array($account->sync_status, ['queued', 'running']) && ! $account->syncClaimIsStale()) data-active="1" @endif>
                                    @if ($account->syncClaimIsStale())
                                        <span class="sync-chip sync-chip-failed">{{ __('profile.bank_accounts.sync_stale') }}</span>
                                    @elseif ($account->sync_status === 'failed')
                                        <span class="sync-chip sync-chip-failed">{{ $account->sync_result }}</span>
                                    @elseif ($account->sync_status === 'running')
                                        <span class="sync-chip"><span class="sync-progress" aria-hidden="true"></span> {{ __('profile.bank_accounts.syncing') }} @if ($account->sync_result) {{ $account->sync_result }} @endif</span>
                                    @elseif ($account->sync_status === 'queued')
                                        <span class="sync-chip">{{ __('profile.bank_accounts.queued') }}</span>
                                    @elseif ($account->sync_status === 'done')
                                        <span class="sync-chip sync-chip-done">{{ __('profile.bank_accounts.synced', ['date' => $account->last_synced_at?->translatedFormat(__('common.date_time_format'))]) }}</span>
                                        <span class="text-xs text-muted">{{ $account->sync_result }}</span>
                                    @else
                                        <span class="text-xs text-muted">{{ __('profile.bank_accounts.never_synced') }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('bank-accounts.edit', $account->id) }}" class="btn-secondary">{{ __('profile.bank_accounts.rename') }}</a>
                                <form method="POST" action="{{ route('bank-accounts.sync', $account->id) }}">
                                    @csrf
                                    <button type="submit" class="btn-primary" data-sync-button="{{ $account->id }}" @if (in_array($account->sync_status, ['queued', 'running']) && ! $account->syncClaimIsStale()) disabled @endif>{{ __('profile.bank_accounts.sync_now') }}</button>
                                </form>
                                <form method="POST" action="{{ route('bank-accounts.destroy', $account->id) }}" data-confirm="{{ __('profile.bank_accounts.remove_confirm') }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-ghost text-danger">{{ __('profile.bank_accounts.remove') }}</button>
                                </form>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="rounded-lg border border-dashed border-control p-5 text-sm text-muted">
                        <p>{{ __('profile.bank_accounts.empty') }}</p>
                        <p class="mt-2"><a href="{{ route('bank-accounts.create') }}" class="link">{{ __('profile.bank_accounts.empty_add_one') }}</a> {{ __('profile.bank_accounts.empty_middle') }} <a href="{{ route('transactions.index') }}" class="link">{{ __('profile.bank_accounts.empty_manual') }}</a>.</p>
                    </div>
                @endforelse
            </div>
        </section>
    </div>

    <section aria-labelledby="mcp-access-title" class="card mt-6">
        <h2 id="mcp-access-title" class="text-xl font-semibold">{{ __('profile.mcp.title') }}</h2>
        <p class="help">
            {{ __('profile.mcp.help_before') }} <code class="break-all">{{ url('/mcp') }}</code> {{ __('profile.mcp.help_after') }}
        </p>

        @if (session('new_mcp_token'))
            <div class="mt-4 rounded-lg border border-line bg-surface-alt p-4" role="alert">
                <p class="text-sm font-medium">{{ __('profile.mcp.copy_now') }}</p>
                <code class="mt-2 block break-all rounded-lg bg-surface p-3 text-sm">{{ session('new_mcp_token') }}</code>
                <p class="help">{{ __('profile.mcp.example_config') }}</p>
                <pre class="mt-2 overflow-x-auto rounded-lg bg-surface p-3 text-xs">{ "mcpServers": { "eagle": { "url": "{{ url('/mcp') }}", "headers": { "Authorization": "Bearer {{ session('new_mcp_token') }}" } } } }</pre>
            </div>
        @endif

        <form method="POST" action="{{ route('mcp.tokens.store') }}" class="mt-6 space-y-4">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="mcp_token_name" class="label">{{ __('profile.mcp.token_name') }}</label>
                    <input type="text" name="name" id="mcp_token_name" required maxlength="255" value="{{ old('name') }}" placeholder="{{ __('profile.mcp.token_name_placeholder') }}" class="input" @if ($errors->has('name')) aria-describedby="name-error" @endif aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}">
                    @include('partials.field-error', ['field' => 'name'])
                </div>
                <div>
                    <label for="mcp_token_scope" class="label">{{ __('profile.mcp.permission') }}</label>
                    <select name="scope" id="mcp_token_scope" class="input" @if ($errors->has('scope')) aria-describedby="scope-error" @endif aria-invalid="{{ $errors->has('scope') ? 'true' : 'false' }}">
                        <option value="read" @selected(old('scope', 'read') === 'read')>{{ __('profile.mcp.read_only') }}</option>
                        <option value="full" @selected(old('scope') === 'full')>{{ __('profile.mcp.full_control') }}</option>
                    </select>
                    @include('partials.field-error', ['field' => 'scope'])
                </div>
            </div>
            <button type="submit" class="btn-primary">{{ __('profile.mcp.create') }}</button>
        </form>

        <div class="mt-6">
            <h3 class="font-semibold">{{ __('profile.mcp.your_tokens') }}</h3>
            @if ($mcpTokens->isEmpty())
                <p class="help">{{ __('profile.mcp.no_tokens') }}</p>
            @else
                <ul class="mt-3 space-y-3">
                    @foreach ($mcpTokens as $token)
                        <li class="rounded-lg border border-line p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h4 class="break-words font-medium">{{ $token->name }}</h4>
                                <span class="rounded-full bg-surface-alt px-2 py-1 text-xs font-medium">{{ $token->scope === 'full' ? __('profile.mcp.full_control') : __('profile.mcp.read_only') }}</span>
                            </div>
                            <p class="help">
                                {{ __('profile.mcp.created', ['date' => $token->created_at->translatedFormat(__('common.date_format'))]) }}
                                @if ($token->last_used_at)
                                    {{ __('profile.mcp.last_used', ['date' => $token->last_used_at->translatedFormat(__('common.date_time_format'))]) }}
                                @else
                                    {{ __('profile.mcp.never_used') }}
                                @endif
                            </p>
                            <div class="mt-4 flex flex-wrap items-end gap-2">
                                <form method="POST" action="{{ route('mcp.tokens.update', $token->id) }}" class="flex min-w-0 flex-1 flex-wrap items-end gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <div class="min-w-0 flex-1">
                                        <label for="mcp-token-scope-{{ $token->id }}" class="label">{{ __('profile.mcp.permission') }}</label>
                                        <select name="scope" id="mcp-token-scope-{{ $token->id }}" class="input">
                                            <option value="read" @selected($token->scope === 'read')>{{ __('profile.mcp.read_only') }}</option>
                                            <option value="full" @selected($token->scope === 'full')>{{ __('profile.mcp.full_control') }}</option>
                                        </select>
                                    </div>
                                    <button type="submit" class="btn-secondary">{{ __('common.actions.save') }}</button>
                                </form>
                                <form method="POST" action="{{ route('mcp.tokens.destroy', $token->id) }}" data-confirm="{{ __('profile.mcp.revoke_confirm') }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-ghost text-danger">{{ __('profile.mcp.revoke') }}</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
@endsection

@push('head')
    <link rel="stylesheet" href="{{ asset('css/ui.css') }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/sync-status.js') }}" defer></script>
@endpush
