@extends('layouts.app')

@section('title', 'Planned transactions')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Planned transactions</h1>
            <p class="help">Plan future debits, credits and refunds, then confirm them when the money actually moves.</p>
        </div>
        <a href="{{ route('transactions.index') }}" class="btn-secondary self-start sm:self-auto">View actual transactions</a>
    </div>

    <div class="mb-6 flex items-start gap-3 rounded-xl border border-primary/30 bg-primary/5 p-4 text-sm" role="note">
        <span aria-hidden="true" class="font-bold text-primary">i</span>
        <p><strong class="font-semibold">Pending means planned, not spent.</strong> Pending movements stay out of realized totals. Confirm a movement manually or choose a suggested actual transaction when its planned date is overdue. Manual and bank-synced transactions can both be matched.</p>
    </div>

    @if ($budgets->isEmpty())
        <div class="card py-10 text-center">
            <h2 class="text-lg font-semibold">Create a budget first</h2>
            <p class="mt-2 text-muted">Planned movements are categorized into one of your budgets.</p>
            <a href="{{ route('budgets.create') }}" class="btn-primary mt-5">Create a budget</a>
        </div>
    @else
        <div class="grid items-start gap-6 lg:grid-cols-[22rem_minmax(0,1fr)]">
            <section aria-labelledby="add-planned-title" class="card lg:sticky lg:top-6">
                <h2 id="add-planned-title" class="text-lg font-semibold">Plan a movement</h2>
                <p class="help mb-5">Add the expected date now. You can confirm the actual date later.</p>
                @include('planned-transactions._form')
            </section>

            <div class="min-w-0">
                <section aria-label="Planned transaction summary" class="mb-6 grid gap-4 sm:grid-cols-2">
                    <div class="card">
                        <h2 class="text-sm font-medium text-muted">Pending {{ $hasFilters ? 'in this view' : '' }}</h2>
                        <p class="mt-2 text-2xl font-bold">{{ $pendingCount }} <span class="text-base font-medium">{{ \Illuminate\Support\Str::plural('movement', $pendingCount) }}</span></p>
                        <p class="mt-1 text-lg {{ $pendingTotal < 0 ? 'amount-negative' : ($pendingTotal > 0 ? 'amount-positive' : '') }}">{{ \App\Support\Money::format($pendingTotal, true) }}</p>
                        <p class="help">Not included in realized totals. Debits are negative; credits and refunds are positive.</p>
                    </div>
                    <div class="card">
                        <h2 class="text-sm font-medium text-muted">Confirmed {{ $hasFilters ? 'in this view' : '' }}</h2>
                        <p class="mt-2 text-2xl font-bold">{{ $completedCount }} <span class="text-base font-medium">{{ \Illuminate\Support\Str::plural('movement', $completedCount) }}</span></p>
                        <p class="mt-1 text-lg {{ $completedTotal < 0 ? 'amount-negative' : ($completedTotal > 0 ? 'amount-positive' : '') }}">{{ \App\Support\Money::format($completedTotal, true) }}</p>
                        <p class="help">Included in realized totals. Debits are negative; credits and refunds are positive.</p>
                    </div>
                </section>

                <form method="GET" action="{{ route('planned-transactions.index') }}" class="card mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Filter planned transactions">
                    <div>
                        <label for="filter-status" class="label">Status</label>
                        <select name="status" id="filter-status" class="input">
                            <option value="all" @selected($status === 'all')>All statuses</option>
                            <option value="pending" @selected($status === 'pending')>Pending</option>
                            <option value="completed" @selected($status === 'completed')>Confirmed</option>
                        </select>
                    </div>
                    <div>
                        <label for="filter-type" class="label">Type</label>
                        <select name="type" id="filter-type" class="input">
                            <option value="all" @selected($type === 'all')>All types</option>
                            <option value="debit" @selected($type === 'debit')>Debit</option>
                            <option value="credit" @selected($type === 'credit')>Credit</option>
                            <option value="refund" @selected($type === 'refund')>Refund</option>
                        </select>
                    </div>
                    <div>
                        <label for="filter-budget" class="label">Budget</label>
                        <select name="budget" id="filter-budget" class="input">
                            <option value="">All budgets</option>
                            @foreach ($budgets as $budget)
                                <option value="{{ $budget->id }}" @selected($budgetFilter?->id === $budget->id)>{{ $budget->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-end gap-2">
                        <button type="submit" class="btn-secondary flex-1">Apply filters</button>
                        @if ($hasFilters)
                            <a href="{{ route('planned-transactions.index') }}" class="btn-ghost px-2" aria-label="Reset planned transaction filters">Reset</a>
                        @endif
                    </div>
                </form>

                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-lg font-semibold">Your plan</h2>
                    <p class="text-sm text-muted" aria-live="polite">{{ $transactions->count() }} {{ \Illuminate\Support\Str::plural('movement', $transactions->count()) }} shown</p>
                </div>

                @if ($transactions->isEmpty())
                    <div class="card py-10 text-center">
                        <h3 class="text-lg font-semibold">{{ $hasFilters ? 'No movements match these filters' : 'No planned movements yet' }}</h3>
                        <p class="mt-2 text-muted">{{ $hasFilters ? 'Try another status, type or budget.' : 'Use the form to add your first future debit, credit or refund.' }}</p>
                        @if ($hasFilters)
                            <a href="{{ route('planned-transactions.index') }}" class="btn-secondary mt-5">Reset filters</a>
                        @endif
                    </div>
                @else
                    @if ($pendingTransactions->isNotEmpty())
                        <section aria-labelledby="pending-movements-title" class="mb-8">
                            <div class="mb-3 flex items-center justify-between gap-3">
                                <h3 id="pending-movements-title" class="font-semibold">Needs confirmation</h3>
                                <span class="badge">{{ $pendingTransactions->count() }} pending</span>
                            </div>
                            <ul class="space-y-4">
                                @foreach ($pendingTransactions as $transaction)
                                    @include('planned-transactions._transaction', ['transaction' => $transaction, 'matchingTransactions' => $matchSuggestions->get($transaction->id, collect())])
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @if ($completedTransactions->isNotEmpty())
                        <section aria-labelledby="completed-movements-title">
                            <div class="mb-3 flex items-center justify-between gap-3">
                                <h3 id="completed-movements-title" class="font-semibold">Confirmed movements</h3>
                                <span class="badge">{{ $completedTransactions->count() }} confirmed</span>
                            </div>
                            <ul class="space-y-4">
                                @foreach ($completedTransactions as $transaction)
                                    @include('planned-transactions._transaction', ['transaction' => $transaction])
                                @endforeach
                            </ul>
                        </section>
                    @endif
                @endif
            </div>
        </div>
    @endif
@endsection
