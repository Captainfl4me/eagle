<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'Laravel') }} - Transactions</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-background text-text flex min-h-screen flex-col">
    @include('partials.header')
        <div class="w-full max-w-lg mx-auto px-4 py-8 space-y-6">
            <h1 class="text-2xl font-bold text-center">Transactions</h1>

            <!-- Month navigation -->
            <div class="flex items-center justify-between gap-2">
                <a href="{{ route('transactions.index', array_filter(['month' => $prevMonth, 'filter' => $uncategorizedOnly ? 'uncategorized' : null, 'budget' => $budgetFilter?->id])) }}" class="px-3 py-1 rounded-md border border-line bg-surface hover:bg-surface-alt text-sm">&larr; {{ \Carbon\Carbon::parse($prevMonth.'-01')->format('M Y') }}</a>
                <span class="font-semibold">{{ \Carbon\Carbon::parse($month.'-01')->format('F Y') }}</span>
                <a href="{{ route('transactions.index', array_filter(['month' => $nextMonth, 'filter' => $uncategorizedOnly ? 'uncategorized' : null, 'budget' => $budgetFilter?->id])) }}" class="px-3 py-1 rounded-md border border-line bg-surface hover:bg-surface-alt text-sm">{{ \Carbon\Carbon::parse($nextMonth.'-01')->format('M Y') }} &rarr;</a>
            </div>

            <!-- Filter toggle: all transactions, or only those awaiting categorization -->
            <div class="flex flex-wrap items-center justify-center gap-2 text-sm">
                <a href="{{ route('transactions.index', ['month' => $month]) }}"
                   class="px-3 py-1 rounded-md border text-sm {{ ! $uncategorizedOnly && ! $budgetFilter ? 'border-transparent bg-primary text-white' : 'border-line bg-surface hover:bg-surface-alt' }}">All</a>
                <a href="{{ route('transactions.index', ['month' => $month, 'filter' => 'uncategorized']) }}"
                   class="px-3 py-1 rounded-md border text-sm {{ $uncategorizedOnly ? 'border-transparent bg-primary text-white' : 'border-line bg-surface hover:bg-surface-alt' }}">Uncategorized only</a>

                <!-- Per-budget filter: GET form, no JS required (data-autosubmit
                     in public/js/autosubmit.js submits on change when JS runs) -->
                <form method="GET" action="{{ route('transactions.index') }}" class="flex items-center gap-1">
                    <input type="hidden" name="month" value="{{ $month }}" />
                    <select name="budget" data-autosubmit aria-label="Filter by budget"
                            class="px-2 py-1 rounded-md border text-sm {{ $budgetFilter ? 'border-transparent bg-primary text-white' : 'border-line bg-surface' }}">
                        <option value="" @selected(! $budgetFilter)>All budgets</option>
                        @foreach ($budgets as $b)
                            <option value="{{ $b->id }}" @selected($budgetFilter?->id === $b->id)>{{ $b->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="clickable px-2 py-1 rounded-md border border-line bg-surface hover:bg-surface-alt text-sm">Filter</button>
                </form>

                <a href="{{ route('category-rules.index') }}" class="ml-2 text-sm text-muted hover:underline">Categorization rules</a>
            </div>

            @if (session('status'))
                <div class="p-3 text-sm bg-surface-alt text-text rounded">{{ session('status') }}</div>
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

            <!-- Add a transaction (categorized against an existing budget), in a modal -->
            @if ($budgets->isEmpty())
                <p class="text-center text-muted">Create a budget first to categorize transactions.</p>
            @else
                <div class="text-center">
                    <button type="button" data-modal-open="add-transaction-modal"
                            class="clickable px-3 py-1.5 rounded-md bg-primary text-white text-sm font-medium hover:opacity-90">Add transaction</button>
                </div>
            @endif

            @if ($transactions->isEmpty())
                <p class="text-center text-muted">
                    @if ($uncategorizedOnly)
                        No uncategorized transactions for {{ \Carbon\Carbon::parse($month.'-01')->format('F Y') }}.
                    @else
                        No transactions for {{ \Carbon\Carbon::parse($month.'-01')->format('F Y') }}.
                    @endif
                </p>
            @else
                <div class="flex justify-between items-center p-3 border border-line rounded-lg bg-surface-alt text-sm">
                    <span class="font-semibold">Net total</span>
                    <span class="font-semibold {{ $total < 0 ? 'text-red-600 dark:text-red-400' : ($total > 0 ? 'text-green-600 dark:text-green-400' : '') }}">
                        {{ $total < 0 ? '−' : ($total > 0 ? '+' : '') }}${{ number_format(abs($total), 2) }}
                    </span>
                </div>
                <ul class="space-y-2">
                    @foreach ($transactions as $t)
                        <li class="p-3 border border-line rounded-lg bg-surface">
                            <div class="flex flex-wrap justify-between items-center gap-2">
                                <div class="min-w-0">
                                    <p class="font-medium">
                                        {{ $t->budget?->name ?? 'Uncategorized' }}
                                        <span class="text-muted font-normal">· {{ $t->date->format('M j, Y') }}</span>
                                        @if ($t->bank_account_id)
                                            <span class="text-xs px-1.5 py-0.5 rounded bg-surface-alt border border-line text-muted align-middle">synced</span>
                                        @endif
                                    </p>
                                    <p class="text-sm text-muted">
                                        @if ($t->is_credit)
                                            <span class="text-green-600 dark:text-green-400">+${{ number_format($t->amount, 2) }}</span>
                                        @else
                                            −${{ number_format($t->amount, 2) }}
                                        @endif
                                        @if ($t->description) · {{ $t->description }} @endif
                                    </p>
                                </div>
                            </div>
                            <form method="POST" action="{{ route('transactions.update', $t->id) }}" class="flex flex-wrap items-center gap-2 mt-2 pt-2 border-t border-line">
                                @csrf
                                @method('PATCH')
                                @if ($uncategorizedOnly)
                                    <input type="hidden" name="filter" value="uncategorized" />
                                @endif
                                @if ($budgetFilter)
                                    <input type="hidden" name="budget" value="{{ $budgetFilter->id }}" />
                                @endif
                                <span class="sr-only">Edit transaction</span>
                                <select name="budget_id" aria-label="Budget"
                                        class="rounded-md border border-line bg-surface text-text shadow-sm text-sm">
                                    <option value="" @selected($t->budget_id === null)>Uncategorized</option>
                                    @foreach ($budgets as $budget)
                                        <option value="{{ $budget->id }}" @selected($t->budget_id == $budget->id)>{{ $budget->name }}</option>
                                    @endforeach
                                </select>
                                <input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount', number_format((float) $t->amount, 2, '.', '')) }}" required
                                       aria-label="Amount"
                                       class="rounded-md border border-line bg-surface text-text shadow-sm text-sm w-24" />
                                <input type="text" name="description" value="{{ old('description', $t->description) }}" maxlength="255"
                                       aria-label="Description"
                                       class="flex-1 min-w-[8rem] rounded-md border border-line bg-surface text-text shadow-sm text-sm" />
                                <button type="submit" class="inline-block px-2 py-1 select-none text-sm text-primary hover:underline">Save</button>
                            </form>
                            <form method="POST" action="{{ route('transactions.destroy', $t->id) }}" data-confirm="Delete this transaction?" class="mt-1 text-right">
                                @csrf
                                @method('DELETE')
                                @if ($uncategorizedOnly)
                                    <input type="hidden" name="filter" value="uncategorized" />
                                @endif
                                @if ($budgetFilter)
                                    <input type="hidden" name="budget" value="{{ $budgetFilter->id }}" />
                                @endif
                                <button type="submit" class="inline-block px-2 py-1 select-none text-sm text-red-600 dark:text-red-400 hover:underline">Delete</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- Add-transaction modal: opened by the button above (public/js/modal.js is
             CSP-safe, like confirm.js). Rendered already open when the store form
             failed validation, so the user lands back inside it with the errors. --}}
        @unless ($budgets->isEmpty())
            <div id="add-transaction-modal" data-modal {{ $errors->hasBag('storeTransaction') ? '' : 'hidden' }}
                 class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                <div class="w-full max-w-lg p-4 border border-line rounded-lg bg-surface shadow-lg">
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="font-semibold">Add transaction</h2>
                        <button type="button" data-modal-close aria-label="Close"
                                class="clickable px-2 py-0.5 text-muted hover:text-text rounded-md">&times;</button>
                    </div>

                    @if ($errors->hasBag('storeTransaction'))
                        <div class="mb-3 p-3 text-sm bg-surface-alt text-text rounded border border-line">
                            <ul class="space-y-1 list-disc list-inside text-red-600 dark:text-red-400">
                                @foreach ($errors->getBag('storeTransaction')->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('transactions.store', ['month' => $month]) }}" class="space-y-3">
                        @csrf
                        <div class="grid grid-cols-2 gap-3">
                            <label class="text-sm space-y-1">
                                <span class="text-muted">Budget (category)</span>
                                <select name="budget_id" required class="w-full rounded-md border border-line bg-surface text-text shadow-sm text-sm">
                                    @foreach ($budgets as $budget)
                                        <option value="{{ $budget->id }}" @selected(old('budget_id') == $budget->id)>{{ $budget->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="text-sm space-y-1">
                                <span class="text-muted">Date</span>
                                <input type="date" name="date" value="{{ old('date', $month.'-01') }}" required
                                       min="{{ $month }}-01" max="{{ \Carbon\Carbon::parse($month.'-01')->endOfMonth()->format('Y-m-d') }}"
                                       class="w-full rounded-md border border-line bg-surface text-text shadow-sm text-sm" />
                            </label>
                            <label class="text-sm space-y-1">
                                <span class="text-muted">Amount</span>
                                <input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" required
                                       class="w-full rounded-md border border-line bg-surface text-text shadow-sm text-sm" />
                            </label>
                            <label class="text-sm space-y-1">
                                <span class="text-muted">Description</span>
                                <input type="text" name="description" value="{{ old('description') }}" maxlength="255"
                                       class="w-full rounded-md border border-line bg-surface text-text shadow-sm text-sm" />
                            </label>
                        </div>
                        <div class="flex gap-2">
                            <button type="submit" class="flex-1 px-3 py-2 rounded-md bg-primary text-white text-sm font-medium hover:opacity-90">Add transaction</button>
                            <button type="button" data-modal-close class="clickable px-3 py-2 rounded-md border border-line bg-surface text-sm hover:bg-surface-alt">Cancel</button>
                        </div>
                    </form>
                </div>
            </div>
        @endunless

        <script src="{{ asset('js/modal.js') }}" defer></script>
        <script src="{{ asset('js/autosubmit.js') }}" defer></script>
    </body>
</html>
