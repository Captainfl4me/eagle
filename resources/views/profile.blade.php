@extends('layouts.app')

@section('title', 'Profile')

@section('content')
    <div class="page-header">
        <div class="flex items-center gap-4">
            <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-surface-alt text-xl font-bold text-text" aria-hidden="true">{{ strtoupper(substr(Auth::user()->username, 0, 1)) }}</div>
            <div>
                <h1 class="page-title">Profile</h1>
                <p class="help">{{ Auth::user()->username }}</p>
            </div>
        </div>
    </div>

    <div class="grid items-start gap-6 lg:grid-cols-2">
        <section aria-labelledby="account-settings-title" class="card">
            <h2 id="account-settings-title" class="text-xl font-semibold">Account settings</h2>
            <p class="help">Change your password or end this session.</p>
            <form method="POST" action="{{ route('profile.password') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label for="current_password" class="label">Current password</label>
                    <input type="password" name="current_password" id="current_password" required autocomplete="current-password" class="input" @if ($errors->has('current_password')) aria-describedby="current_password-error" @endif aria-invalid="{{ $errors->has('current_password') ? 'true' : 'false' }}">
                    @include('partials.field-error', ['field' => 'current_password'])
                </div>
                <div>
                    <label for="new_password" class="label">New password</label>
                    <input type="password" name="new_password" id="new_password" required minlength="8" autocomplete="new-password" class="input" @if ($errors->has('new_password')) aria-describedby="new_password-error" @endif aria-invalid="{{ $errors->has('new_password') ? 'true' : 'false' }}">
                    @include('partials.field-error', ['field' => 'new_password'])
                </div>
                <div>
                    <label for="new_password_confirmation" class="label">Confirm new password</label>
                    <input type="password" name="new_password_confirmation" id="new_password_confirmation" required minlength="8" autocomplete="new-password" class="input">
                </div>
                <button type="submit" class="btn-primary w-full">Update Password</button>
            </form>
            <form method="POST" action="{{ route('logout') }}" class="mt-4 border-t border-line pt-4">
                @csrf
                <button type="submit" class="btn-secondary w-full">Log out</button>
            </form>
        </section>

        <section aria-labelledby="bank-accounts-title" class="card">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="bank-accounts-title" class="text-xl font-semibold">Bank accounts</h2>
                    <p class="help">Sync transactions automatically or add them manually.</p>
                </div>
                <a href="{{ route('bank-accounts.create') }}" class="btn-primary">Add bank</a>
            </div>

            <div id="bank-accounts-list" data-status-url="{{ route('bank-accounts.statuses') }}" class="mt-6 space-y-3">
                @forelse ($bankAccounts as $account)
                    <article class="rounded-lg border border-line p-4" data-account="{{ $account->id }}">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <h3 class="break-words font-medium">{{ $account->name }}</h3>
                                <p class="text-sm text-muted">woob: {{ $account->backend }} · {{ $account->account_id }}</p>
                                <div data-sync-for="{{ $account->id }}" aria-live="polite" @if (in_array($account->sync_status, ['queued', 'running']) && ! $account->syncClaimIsStale()) data-active="1" @endif>
                                    @if ($account->syncClaimIsStale())
                                        <span class="sync-chip sync-chip-failed">previous sync was interrupted · sync again</span>
                                    @elseif ($account->sync_status === 'failed')
                                        <span class="sync-chip sync-chip-failed">{{ $account->sync_result }}</span>
                                    @elseif ($account->sync_status === 'running')
                                        <span class="sync-chip"><span class="sync-progress" aria-hidden="true"></span> Syncing… @if ($account->sync_result) {{ $account->sync_result }} @endif</span>
                                    @elseif ($account->sync_status === 'queued')
                                        <span class="sync-chip">queued…</span>
                                    @elseif ($account->sync_status === 'done')
                                        <span class="sync-chip sync-chip-done">synced {{ $account->last_synced_at?->format('M j, Y H:i') }}</span>
                                        <span class="text-xs text-muted">{{ $account->sync_result }}</span>
                                    @else
                                        <span class="text-xs text-muted">Never synced</span>
                                    @endif
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('bank-accounts.edit', $account->id) }}" class="btn-secondary">Rename</a>
                                <form method="POST" action="{{ route('bank-accounts.sync', $account->id) }}">
                                    @csrf
                                    <button type="submit" class="btn-primary" data-sync-button="{{ $account->id }}" @if (in_array($account->sync_status, ['queued', 'running']) && ! $account->syncClaimIsStale()) disabled @endif>Sync now</button>
                                </form>
                                <form method="POST" action="{{ route('bank-accounts.destroy', $account->id) }}" data-confirm="Remove this bank account? Synced transactions are kept.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-ghost text-danger">Remove</button>
                                </form>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="rounded-lg border border-dashed border-control p-5 text-sm text-muted">
                        <p>No bank accounts yet.</p>
                        <p class="mt-2"><a href="{{ route('bank-accounts.create') }}" class="link">Add one</a> to sync transactions automatically, or keep adding <a href="{{ route('transactions.index') }}" class="link">manual transactions</a>.</p>
                    </div>
                @endforelse
            </div>
        </section>
    </div>

    <section aria-labelledby="mcp-access-title" class="card mt-6">
        <h2 id="mcp-access-title" class="text-xl font-semibold">MCP access (AI agents)</h2>
        <p class="help">
            Connect an AI agent through <code class="break-all">{{ url('/mcp') }}</code> with a bearer token.
            Read-only tokens can list budgets, computed realized amounts, transactions, reallocations, bank account status and category rules.
            Full-control tokens can also manage them and sync existing bank accounts. Bank credentials are never exposed through MCP.
        </p>

        @if (session('new_mcp_token'))
            <div class="mt-4 rounded-lg border border-line bg-surface-alt p-4" role="alert">
                <p class="text-sm font-medium">Copy this token now — it will not be shown again:</p>
                <code class="mt-2 block break-all rounded-lg bg-surface p-3 text-sm">{{ session('new_mcp_token') }}</code>
                <p class="help">Example agent configuration:</p>
                <pre class="mt-2 overflow-x-auto rounded-lg bg-surface p-3 text-xs">{ "mcpServers": { "eagle": { "url": "{{ url('/mcp') }}", "headers": { "Authorization": "Bearer {{ session('new_mcp_token') }}" } } } }</pre>
            </div>
        @endif

        <form method="POST" action="{{ route('mcp.tokens.store') }}" class="mt-6 space-y-4">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="mcp_token_name" class="label">Token name</label>
                    <input type="text" name="name" id="mcp_token_name" required maxlength="255" value="{{ old('name') }}" placeholder="e.g. My agent" class="input" @if ($errors->has('name')) aria-describedby="name-error" @endif aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}">
                    @include('partials.field-error', ['field' => 'name'])
                </div>
                <div>
                    <label for="mcp_token_scope" class="label">Permission</label>
                    <select name="scope" id="mcp_token_scope" class="input" @if ($errors->has('scope')) aria-describedby="scope-error" @endif aria-invalid="{{ $errors->has('scope') ? 'true' : 'false' }}">
                        <option value="read" @selected(old('scope', 'read') === 'read')>Read-only</option>
                        <option value="full" @selected(old('scope') === 'full')>Full control</option>
                    </select>
                    @include('partials.field-error', ['field' => 'scope'])
                </div>
            </div>
            <button type="submit" class="btn-primary">Create token</button>
        </form>

        <div class="mt-6">
            <h3 class="font-semibold">Your tokens</h3>
            @if ($mcpTokens->isEmpty())
                <p class="help">No MCP tokens yet.</p>
            @else
                <ul class="mt-3 space-y-3">
                    @foreach ($mcpTokens as $token)
                        <li class="rounded-lg border border-line p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h4 class="break-words font-medium">{{ $token->name }}</h4>
                                <span class="rounded-full bg-surface-alt px-2 py-1 text-xs font-medium">{{ $token->scope === 'full' ? 'Full control' : 'Read-only' }}</span>
                            </div>
                            <p class="help">
                                Created {{ $token->created_at->format('Y-m-d') }}
                                @if ($token->last_used_at)
                                    · Last used {{ $token->last_used_at->format('Y-m-d H:i') }}
                                @else
                                    · Never used
                                @endif
                            </p>
                            <div class="mt-4 flex flex-wrap items-end gap-2">
                                <form method="POST" action="{{ route('mcp.tokens.update', $token->id) }}" class="flex min-w-0 flex-1 flex-wrap items-end gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <div class="min-w-0 flex-1">
                                        <label for="mcp-token-scope-{{ $token->id }}" class="label">Permission</label>
                                        <select name="scope" id="mcp-token-scope-{{ $token->id }}" class="input">
                                            <option value="read" @selected($token->scope === 'read')>Read-only</option>
                                            <option value="full" @selected($token->scope === 'full')>Full control</option>
                                        </select>
                                    </div>
                                    <button type="submit" class="btn-secondary">Save</button>
                                </form>
                                <form method="POST" action="{{ route('mcp.tokens.destroy', $token->id) }}" data-confirm="Revoke this MCP token?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-ghost text-danger">Revoke</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('js/sync-status.js') }}" defer></script>
@endpush
