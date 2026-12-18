<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ config('app.name', 'Laravel') }} - Profile</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-background text-text flex p-6 lg:p-8 items-center lg:justify-center min-h-screen flex-col">
        <div class="w-full lg:max-w-md max-w-[335px] space-y-8">
            <div class="flex justify-between items-start">
                <a href="/" class="text-sm text-muted hover:text-text">← Back to Home</a>
                <h1 class="text-2xl font-semibold text-center flex-1">Profile</h1>
            </div>
            
            <!-- Status message -->
            @if (session('status'))
                <div class="mb-4 p-4 bg-green-100 dark:bg-green-900 border-l-4 border-green-500 dark:border-green-400 text-green-700 dark:text-green-300" role="alert">
                    {{ session('status') }}
                </div>
            @endif

            <div class="bg-surface border border-line rounded-lg shadow-md p-6">
                <div class="space-y-6">
                    <!-- User Info -->
                    <div class="text-center">
                        <div class="flex items-center justify-center h-16 w-16 mb-4 rounded-full bg-surface-alt text-text text-lg font-bold">
                            {{ strtoupper(substr(Auth::user()->username, 0, 1)) }}
                        </div>
                        <h2 class="text-xl font-semibold text-text">{{ Auth::user()->username }}</h2>
                        <p class="text-sm text-muted">Username</p>
                    </div>

                    <!-- Change Password Form -->
                    <form method="POST" action="{{ route('profile.password') }}" class="space-y-4">
                        @csrf

                        <div>
                            <label for="current_password" class="block text-sm font-medium mb-2">Current Password</label>
                            <input 
                                type="password" 
                                name="current_password" 
                                id="current_password" 
                                required 
                                class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>

                        <div>
                            <label for="new_password" class="block text-sm font-medium mb-2">New Password</label>
                            <input 
                                type="password" 
                                name="new_password" 
                                id="new_password" 
                                required 
                                class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>

                        <div>
                            <label for="new_password_confirmation" class="block text-sm font-medium mb-2">Confirm New Password</label>
                            <input 
                                type="password" 
                                name="new_password_confirmation" 
                                id="new_password_confirmation" 
                                required 
                                class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>

                        <div class="flex items-center justify-between">
                            <button 
                                type="submit" 
                                class="w-full bg-primary text-white py-2 px-4 rounded-lg hover:bg-secondary transition-colors"
                            >
                                Update Password
                            </button>
                        </div>
                    </form>

                    <!-- Logout Button -->
                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <button
                            type="submit"
                            class="w-full bg-red-600 text-white py-2 px-4 rounded-lg hover:bg-red-700 transition-colors"
                        >
                            Logout
                        </button>
                    </form>
                </div>
            </div>

            <!-- MCP access (connect an AI agent to this account) -->
            <div class="bg-surface border border-line rounded-lg shadow-md p-6">
                <h2 class="text-lg font-semibold text-text mb-2">MCP access (AI agents)</h2>
                <p class="text-sm text-muted mb-4">
                    Connect an AI agent to your Eagle account through the built-in MCP server at
                    <code class="px-1 py-0.5 rounded bg-surface-alt text-text break-all">{{ url('/mcp') }}</code>.
                    Create a token below and send it as a bearer token. Read-only tokens can list your budgets,
                    computed realized amounts, transactions, reallocations, bank account status and category rules;
                    full-control tokens can also manage them and sync existing bank accounts. Bank credentials are
                    never exposed through MCP.
                </p>

                @if (session('new_mcp_token'))
                    <div class="mb-4 p-4 bg-yellow-100 dark:bg-yellow-900 border-l-4 border-yellow-500 text-yellow-800 dark:text-yellow-200" role="alert">
                        <p class="text-sm font-medium mb-2">Copy this token now — it will not be shown again:</p>
                        <code class="block px-2 py-1 mb-3 rounded bg-surface text-text break-all text-sm">{{ session('new_mcp_token') }}</code>
                        <p class="text-sm mb-1">Example agent configuration:</p>
                        <pre class="text-xs overflow-x-auto rounded bg-surface p-2 text-text">{ "mcpServers": { "eagle": { "url": "{{ url('/mcp') }}", "headers": { "Authorization": "Bearer {{ session('new_mcp_token') }}" } } } }</pre>
                    </div>
                @endif

                <!-- Create token form -->
                <form method="POST" action="{{ route('mcp.tokens.store') }}" class="space-y-3 mb-6">
                    @csrf
                    <div>
                        <label for="mcp_token_name" class="block text-sm font-medium mb-2">Token name</label>
                        <input
                            type="text"
                            name="name"
                            id="mcp_token_name"
                            required
                            maxlength="255"
                            placeholder="e.g. My agent"
                            class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div>
                        <label for="mcp_token_scope" class="block text-sm font-medium mb-2">Permission</label>
                        <select
                            name="scope"
                            id="mcp_token_scope"
                            class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                            <option value="read" selected>Read-only</option>
                            <option value="full">Full control</option>
                        </select>
                    </div>
                    <button
                        type="submit"
                        class="w-full bg-primary text-white py-2 px-4 rounded-lg hover:bg-secondary transition-colors"
                    >
                        Create Token
                    </button>
                </form>

                <!-- Existing tokens -->
                @if ($mcpTokens->isEmpty())
                    <p class="text-sm text-muted">No MCP tokens yet.</p>
                @else
                    <ul class="space-y-3">
                        @foreach ($mcpTokens as $token)
                            <li class="p-3 border border-line rounded-lg bg-surface-alt">
                                <div class="flex items-center justify-between gap-2 mb-2">
                                    <span class="font-medium text-text">{{ $token->name }}</span>
                                    <span class="text-xs px-2 py-1 rounded {{ $token->scope === 'full' ? 'bg-red-100 text-red-700 dark:bg-red-900 dark:text-red-300' : 'bg-green-100 text-green-700 dark:bg-green-900 dark:text-green-300' }}">
                                        {{ $token->scope === 'full' ? 'Full control' : 'Read-only' }}
                                    </span>
                                </div>
                                <p class="text-xs text-muted mb-3">
                                    Created {{ $token->created_at->format('Y-m-d') }}
                                    @if ($token->last_used_at)
                                        · Last used {{ $token->last_used_at->format('Y-m-d H:i') }}
                                    @else
                                        · Never used
                                    @endif
                                </p>
                                <div class="flex items-center gap-2">
                                    <form method="POST" action="{{ route('mcp.tokens.update', $token->id) }}" class="flex items-center gap-2 flex-1">
                                        @csrf
                                        @method('PATCH')
                                        <select
                                            name="scope"
                                            class="flex-1 px-2 py-1 text-sm rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                                        >
                                            <option value="read" @selected($token->scope === 'read')>Read-only</option>
                                            <option value="full" @selected($token->scope === 'full')>Full control</option>
                                        </select>
                                        <button type="submit" class="px-3 py-1 text-sm bg-primary text-white rounded-lg hover:bg-secondary transition-colors">
                                            Save
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('mcp.tokens.destroy', $token->id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-3 py-1 text-sm bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors">
                                            Revoke
                                        </button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <!-- Bank accounts (sync progress is polled live by js/sync-status.js) -->
            <div class="bg-surface border border-line rounded-lg shadow-md p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-xl font-semibold text-text">Bank accounts</h2>
                    <a href="{{ route('bank-accounts.create') }}" class="inline-block px-4 py-2 bg-primary hover:bg-secondary text-white rounded transition-colors clickable">Add bank</a>
                </div>

                @if (session('status') && str_contains(session('status'), 'bank account'))
                    <div class="mb-4 p-3 text-sm bg-green-100 dark:bg-green-900 border-l-4 border-green-500 dark:border-green-400 text-green-700 dark:text-green-300" role="alert">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-4 p-3 text-sm bg-surface-alt text-text rounded border border-line">
                        <ul class="space-y-1 list-disc list-inside">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div id="bank-accounts-list" data-status-url="{{ route('bank-accounts.statuses') }}">
                    @forelse ($bankAccounts as $account)
                        <div class="p-4 border border-line rounded-lg bg-surface mb-3 last:mb-0 space-y-2" data-account="{{ $account->id }}">
                            <div class="flex flex-wrap justify-between items-center gap-2">
                                <div class="min-w-0">
                                    <p class="font-medium">
                                        {{ $account->name }}
                                        <span class="text-muted font-normal">· woob: {{ $account->backend }} · {{ $account->account_id }}</span>
                                    </p>
                                    <div data-sync-for="{{ $account->id }}" @if (in_array($account->sync_status, ['queued', 'running'])) data-active="1" @endif>
                                        @if ($account->sync_status === 'failed')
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
                                <div class="flex items-center gap-3">
                                    <a href="{{ route('bank-accounts.edit', $account->id) }}" class="inline-block px-2 py-1 select-none text-sm text-primary hover:underline">Rename</a>
                                    <form method="POST" action="{{ route('bank-accounts.sync', $account->id) }}">
                                        @csrf
                                        <button type="submit" class="inline-block px-3 py-1 rounded-md bg-primary text-white text-sm font-medium hover:opacity-90 clickable" data-sync-button="{{ $account->id }}">Sync now</button>
                                    </form>
                                    <form method="POST" action="{{ route('bank-accounts.destroy', $account->id) }}" data-confirm="Remove this bank account? Synced transactions are kept.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-block px-2 py-1 select-none text-sm text-red-600 dark:text-red-400 hover:underline clickable">Remove</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="text-muted text-sm">No bank accounts yet. <a href="{{ route('bank-accounts.create') }}" class="text-primary hover:underline">Add one</a> to sync transactions automatically, or keep adding <a href="{{ route('transactions.index') }}" class="text-primary hover:underline">manual transactions</a>.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <script src="{{ asset('js/sync-status.js') }}" defer></script>
    </body>
</html>