@extends('layouts.app')

@section('title', $budget->name)

@section('content')
    @php
        $prevMonth = $currentMonth->copy()->subMonth();
        $nextMonth = $currentMonth->copy()->addMonth();
        $disablePrev = $prevMonth->lt($budget->start_month);
    @endphp

    <a href="{{ route('budgets.index') }}" class="link text-sm">← Back to budgets</a>
    <div class="page-header mt-4">
        <div class="min-w-0">
            <h1 class="page-title break-words">{{ $budget->name }}</h1>
            <p class="help">Started {{ $budget->start_month->format('F Y') }}</p>
        </div>
        <a href="{{ route('transactions.index', ['month' => $currentMonth->format('Y-m'), 'budget' => $budget->id]) }}" class="btn-primary self-start sm:self-auto">View transactions</a>
    </div>

    @if ($negativeMonths->isNotEmpty())
        <div class="alert alert-error mb-6" role="alert">
            <h2 class="font-semibold">Alert: envelope negative</h2>
            <p class="mt-1">The cumulative envelope goes negative in: {{ $negativeMonths->map(fn ($m) => $m->format('F Y'))->implode(', ') }}.</p>
            <a href="#transfer" class="link mt-2 inline-flex">Resolve with a transfer</a>
        </div>
    @endif

    <section aria-label="Budget summary" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card">
            <h2 class="text-sm font-medium text-muted">Start amount</h2>
            <p class="mt-2 text-xl font-bold">{{ \App\Support\Money::format($budget->start_amount) }}</p>
        </div>
        <div class="card">
            <h2 class="text-sm font-medium text-muted">Envelope balance</h2>
            <p class="mt-2 text-xl font-bold {{ $totalAmount < 0 ? 'text-danger' : 'text-success' }}">{{ \App\Support\Money::format($totalAmount) }}</p>
        </div>
        <div class="card">
            <h2 class="text-sm font-medium text-muted">Budgeted</h2>
            <p class="mt-2 text-xl font-bold">{{ \App\Support\Money::format($budgetedDefault) }}</p>
        </div>
        <div class="card">
            <h2 class="text-sm font-medium text-muted">Spent (net)</h2>
            <p class="mt-2 text-xl font-bold">{{ \App\Support\Money::format($realized) }}</p>
        </div>
    </section>

    <section aria-labelledby="month-navigation-title" class="card mt-6">
        <h2 id="month-navigation-title" class="sr-only">Choose a month</h2>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-center">
            @if (!$disablePrev)
                <a href="{{ route('budgets.show', ['id' => $budget->id, 'month' => $prevMonth->format('Y-m')]) }}" class="btn-secondary" aria-label="Previous month, {{ $prevMonth->format('F Y') }}">← <span class="sm:sr-only lg:not-sr-only">{{ $prevMonth->format('M Y') }}</span></a>
            @else
                <span class="btn-secondary pointer-events-none opacity-40" aria-hidden="true">←</span>
            @endif
            <form method="GET" action="{{ route('budgets.show', $budget->id) }}" class="flex min-w-0 flex-1 flex-col gap-2 sm:max-w-md sm:flex-row sm:items-end">
                <div class="min-w-0 flex-1">
                    <label for="month" class="label">Month</label>
                    <input type="month" name="month" id="month" value="{{ $currentMonth->format('Y-m') }}" min="{{ $budget->start_month->format('Y-m') }}" required class="input" @if ($errors->has('month')) aria-describedby="month-error" @endif aria-invalid="{{ $errors->has('month') ? 'true' : 'false' }}">
                </div>
                <button type="submit" class="btn-secondary">Go</button>
            </form>
            <a href="{{ route('budgets.show', ['id' => $budget->id, 'month' => $nextMonth->format('Y-m')]) }}" class="btn-secondary" aria-label="Next month, {{ $nextMonth->format('F Y') }}"><span class="sm:sr-only lg:not-sr-only">{{ $nextMonth->format('M Y') }}</span> →</a>
        </div>
    </section>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            <section aria-labelledby="month-details-title" class="card">
                <h2 id="month-details-title" class="text-lg font-semibold">Month details</h2>
                <p class="help">{{ $currentMonth->format('F Y') }}</p>
                <form method="POST" action="{{ route('budgets.updateMonth', $budget->id) }}" class="mt-5 space-y-5">
                    @csrf
                    <input type="hidden" name="month" value="{{ ($currentMonth ?? $budget->start_month)->toDateString() }}">
                    @include('partials.field-error', ['field' => 'month', 'id' => 'month-error'])
                    <div>
                        <label for="budgeted_amount" class="label">Budgeted amount ({{ config('app.currency') }})</label>
                        <input type="number" step="0.01" min="0" inputmode="decimal" name="budgeted_amount" value="{{ old('budgeted_amount', number_format($budgetedDefault, 2, '.', '')) }}" id="budgeted_amount" required class="input" @if ($errors->has('budgeted_amount')) aria-describedby="budgeted_amount-error" @endif aria-invalid="{{ $errors->has('budgeted_amount') ? 'true' : 'false' }}">
                        @include('partials.field-error', ['field' => 'budgeted_amount'])
                    </div>
                    <div>
                        <span class="label">Spent (net)</span>
                        <output class="block min-h-11 w-full rounded-lg border border-line bg-surface-alt px-3 py-2 text-muted" aria-live="polite">{{ \App\Support\Money::format($realized) }}</output>
                        @if ($monthRecord !== null)
                            <p class="help">Computed from the transactions categorized into this budget (debits minus credits). <a href="{{ route('transactions.index', ['month' => $currentMonth->format('Y-m'), 'budget' => $budget->id]) }}" class="link">Categorize transactions</a>.</p>
                        @else
                            <p class="help">Computed from this month's categorized transactions, but <strong>not counted in the total above</strong> yet: save this month below to create its record and include it.</p>
                        @endif
                    </div>
                    <button type="submit" class="btn-primary w-full sm:w-auto">Save Month</button>
                </form>
            </section>

            <section id="transfer" aria-labelledby="transfer-title" class="card scroll-mt-6">
                <h2 id="transfer-title" class="text-lg font-semibold">Transfer money</h2>
                <p class="help">Move money into this budget from another budget for {{ $currentMonth->format('F Y') }}.</p>
                <form method="POST" action="{{ route('reallocations.store', $budget->id) }}" class="mt-5 space-y-5">
                    @csrf
                    <div>
                        <label for="recipient_budget" class="label">Recipient budget</label>
                        <input type="text" id="recipient_budget" readonly value="{{ $budget->name }}" class="input bg-surface-alt text-muted">
                    </div>
                    <div>
                        <label for="source_budget_id" class="label">Source budget</label>
                        <select name="source_budget_id" id="source_budget_id" required class="input" @if ($errors->has('source_budget_id')) aria-describedby="source_budget_id-error" @endif aria-invalid="{{ $errors->has('source_budget_id') ? 'true' : 'false' }}">
                            <option value="">Select a budget to transfer from…</option>
                            @foreach ($selectorBudgets as $sb)
                                <option value="{{ $sb->id }}" @selected(old('source_budget_id') == $sb->id)>{{ $sb->name }} — net {{ \App\Support\Money::format($sb->current_net) }}</option>
                            @endforeach
                        </select>
                        @include('partials.field-error', ['field' => 'source_budget_id'])
                    </div>
                    <div>
                        <span class="label">Month</span>
                        <p class="text-sm text-muted">{{ $currentMonth->format('F Y') }}</p>
                        <input type="hidden" name="month" value="{{ $currentMonth->format('Y-m') }}">
                    </div>
                    <div>
                        <label for="reallocation_amount" class="label">Amount ({{ config('app.currency') }})</label>
                        <input type="number" step="0.01" min="0.01" inputmode="decimal" name="amount" id="reallocation_amount" value="{{ old('amount') }}" required class="input" @if ($errors->has('amount')) aria-describedby="reallocation_amount-error" @endif aria-invalid="{{ $errors->has('amount') ? 'true' : 'false' }}">
                        @include('partials.field-error', ['field' => 'amount', 'id' => 'reallocation_amount-error'])
                    </div>
                    <button type="submit" class="btn-primary w-full sm:w-auto">Add Transfer</button>
                </form>
            </section>

            <section aria-labelledby="transfers-title" class="card">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="transfers-title" class="text-lg font-semibold">Transfers · {{ $currentMonth->format('F Y') }}</h2>
                    <a href="{{ route('reallocations.index', $budget->id) }}" class="link text-sm">View all transfers</a>
                </div>
                @if ($reallocations->isEmpty())
                    <p class="mt-4 text-sm text-muted">No transfers for this month.</p>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach ($reallocations as $r)
                            <li class="rounded-lg border border-line p-3">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="font-medium">{{ $r->source->name }} → {{ $r->recipient->name }}</p>
                                        <p class="text-sm text-muted">{{ $r->month->format('F Y') }} · {{ $r->recipient_budget_id === $budget->id ? 'In' : 'Out' }} {{ \App\Support\Money::format($r->amount) }}</p>
                                    </div>
                                    <form method="POST" action="{{ route('reallocations.destroy', [$budget->id, $r->id]) }}" data-confirm="Delete this transfer?">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="month" value="{{ $currentMonth->format('Y-m') }}">
                                        <button type="submit" class="btn-ghost text-danger">Delete</button>
                                    </form>
                                </div>
                                <form method="POST" action="{{ route('reallocations.update', [$budget->id, $r->id]) }}" class="mt-3 flex flex-col gap-2 border-t border-line pt-3 sm:flex-row sm:items-end">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="month" value="{{ $currentMonth->format('Y-m') }}">
                                    <div class="flex-1">
                                        <label for="reallocation-amount-{{ $r->id }}" class="label">Transfer amount</label>
                                        <input type="number" step="0.01" min="0.01" inputmode="decimal" name="amount" id="reallocation-amount-{{ $r->id }}" value="{{ old('amount', (float) $r->amount) }}" required class="input">
                                    </div>
                                    <button type="submit" class="btn-secondary">Save</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="min-w-0 space-y-6 lg:sticky lg:top-6">
            <details class="card" @if ($errors->has('from_month') || $errors->has('to_month') || old('from_month') || old('to_month')) open @endif>
                <summary class="disclosure-summary text-lg font-semibold">Advanced settings</summary>
                <form method="POST" action="{{ route('budgets.updateMonthsRange', $budget->id) }}" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <label for="from_month" class="label">From month</label>
                        <input type="month" name="from_month" id="from_month" value="{{ old('from_month', $budget->start_month->format('Y-m')) }}" min="{{ $budget->start_month->format('Y-m') }}" required class="input">
                        @include('partials.field-error', ['field' => 'from_month'])
                    </div>
                    <div>
                        <label for="to_month" class="label">To month</label>
                        <input type="month" name="to_month" id="to_month" value="{{ old('to_month', $currentMonth->format('Y-m')) }}" min="{{ $budget->start_month->format('Y-m') }}" required class="input">
                        @include('partials.field-error', ['field' => 'to_month'])
                    </div>
                    <div>
                        <label for="range_budgeted_amount" class="label">Budgeted amount</label>
                        <input type="number" step="0.01" min="0" inputmode="decimal" name="budgeted_amount" id="range_budgeted_amount" value="{{ old('budgeted_amount') }}" required class="input">
                        @include('partials.field-error', ['field' => 'budgeted_amount', 'id' => 'range_budgeted_amount-error'])
                    </div>
                    <p class="help">Sets the budgeted amount on every month of the range.</p>
                    <button type="submit" class="btn-primary w-full">Apply to month range</button>
                </form>
            </details>

            <details class="card border-danger/40">
                <summary class="disclosure-summary font-semibold text-danger">Danger zone</summary>
                <div class="mt-4">
                    <h2 class="font-semibold">Delete this budget</h2>
                    <p class="help">This permanently deletes the budget and all its data.</p>
                    <form method="POST" action="{{ route('budgets.destroy', $budget) }}" data-confirm="Are you sure you want to delete this budget and all its data?" class="mt-4">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-danger w-full">Delete Budget</button>
                    </form>
                </div>
            </details>
        </aside>
    </div>
@endsection
