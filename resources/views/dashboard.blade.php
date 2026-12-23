@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Dashboard</h1>
            <p class="help">Your envelope balances and recorded activity for {{ $month->format('F Y') }}.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('budgets.create') }}" class="btn-secondary">Create budget</a>
            @if ($budgets->isNotEmpty())
                <a href="{{ route('transactions.index', ['month' => $month->format('Y-m')]) }}" class="btn-primary">Add transaction</a>
            @endif
        </div>
    </div>

    <nav aria-label="Dashboard month" class="mb-6 flex max-w-xl flex-wrap items-center gap-2">
        <a href="{{ url('/').'?month='.$previousMonth }}" class="btn-secondary px-3" aria-label="Previous month">←</a>
        <form method="GET" action="{{ url('/') }}" class="order-3 flex w-full min-w-0 items-end justify-center gap-2 sm:order-0 sm:w-auto sm:flex-1">
            <div class="min-w-0 flex-1 sm:flex-none">
                <label for="dashboard-month" class="sr-only">Dashboard month</label>
                <input type="month" name="month" id="dashboard-month" value="{{ $month->format('Y-m') }}" required class="input sm:w-auto">
            </div>
            <button type="submit" class="btn-secondary">Go</button>
        </form>
        <a href="{{ url('/').'?month='.$nextMonth }}" class="btn-secondary ml-auto px-3 sm:ml-0" aria-label="Next month">→</a>
    </nav>

    @if ($alerts->isNotEmpty())
        <div class="alert alert-error mb-6" role="alert">
            <h2 class="font-semibold">Alert:</h2>
            <p class="mt-1">The envelope goes negative for the following budget(s). Resolve each one by adding a transfer.</p>
            <ul class="mt-3 space-y-2">
                @foreach ($alerts as $budget)
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-danger/30 p-3">
                        <div>
                            <a href="{{ route('budgets.show', ['id' => $budget->id, 'month' => $budget->negative_months->first()->format('Y-m')]) }}" class="link font-semibold">{{ $budget->name }}</a>
                            <span class="text-sm">— {{ $budget->negative_months->map(fn ($m) => $m->format('F Y'))->implode(', ') }}</span>
                        </div>
                        <a href="{{ route('budgets.show', ['id' => $budget->id, 'month' => $budget->negative_months->first()->format('Y-m')]) }}#transfer" class="btn-secondary">Resolve</a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($budgets->isEmpty())
        <div class="card py-12 text-center">
            <h2 class="text-xl font-semibold">Welcome to your budget dashboard</h2>
            <p class="mx-auto mt-3 max-w-lg leading-relaxed text-muted">Start by creating an envelope. Then add its monthly budgeted amount and categorize transactions to see your balance here.</p>
            <a href="{{ route('budgets.create') }}" class="btn-primary mt-6">Create your first budget</a>
        </div>
    @else
        <section aria-label="Monthly summary" class="mb-6 grid gap-4 sm:grid-cols-3">
            <div class="card">
                <h2 class="text-sm font-medium text-muted">Total envelope balance</h2>
                <p class="mt-2 text-2xl font-bold {{ $totals['envelope'] < 0 ? 'text-danger' : 'text-success' }}">{{ \App\Support\Money::format($totals['envelope']) }}</p>
            </div>
            <div class="card">
                <h2 class="text-sm font-medium text-muted">Budgeted this month</h2>
                <p class="mt-2 text-2xl font-bold">{{ \App\Support\Money::format($totals['budgeted']) }}</p>
            </div>
            <div class="card">
                <h2 class="text-sm font-medium text-muted">Spent (net) this month</h2>
                <p class="mt-2 text-2xl font-bold">{{ \App\Support\Money::format($totals['realized']) }}</p>
            </div>
        </section>

        <div class="mb-8 grid gap-6 lg:grid-cols-2">
            <section aria-labelledby="envelope-chart-title" class="card">
                <h2 id="envelope-chart-title" class="text-lg font-semibold">Envelope balances</h2>
                <p class="help">Signed balances by budget. Negative values appear on the other side of zero.</p>
                <div class="chart-container mt-4">
                    <canvas id="envelope-chart" role="img" aria-label="Signed envelope balances by budget for {{ $month->format('F Y') }}. A data table follows." data-labels='@json($envelope['labels'])' data-values='@json($envelope['values'])'>See the envelope data table below.</canvas>
                </div>
                <details class="mt-4">
                    <summary class="link disclosure-summary text-sm">View envelope data table</summary>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <caption class="sr-only">Envelope balances for {{ $month->format('F Y') }}</caption>
                            <thead><tr><th scope="col" class="py-2 pr-4">Budget</th><th scope="col" class="py-2 text-right">Balance</th></tr></thead>
                            <tbody>
                                @foreach ($budgets as $budget)
                                    <tr class="border-t border-line"><th scope="row" class="py-2 pr-4 font-medium">{{ $budget->name }}</th><td class="py-2 text-right">{{ \App\Support\Money::format($budget->total) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            </section>

            <section aria-labelledby="cashflow-chart-title" class="card">
                <h2 id="cashflow-chart-title" class="text-lg font-semibold">Cash flow · {{ $cashflow['month'] }}</h2>
                <p class="help">Recorded budgeted vs spent (net) amounts for the same selected month.</p>
                <div class="chart-container mt-4">
                    <canvas id="cashflow-chart" role="img" aria-label="Budgeted versus spent net amounts by budget for {{ $month->format('F Y') }}. A data table follows." data-labels='@json($cashflow['labels'])' data-budgeted='@json($cashflow['budgeted'])' data-realized='@json($cashflow['realized'])'>See the cash flow data table below.</canvas>
                </div>
                <details class="mt-4">
                    <summary class="link disclosure-summary text-sm">View cash flow data table</summary>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <caption class="sr-only">Budgeted and spent net amounts for {{ $month->format('F Y') }}</caption>
                            <thead><tr><th scope="col" class="py-2 pr-4">Budget</th><th scope="col" class="py-2 text-right">Budgeted</th><th scope="col" class="py-2 text-right">Spent (net)</th></tr></thead>
                            <tbody>
                                @foreach ($budgets as $budget)
                                    <tr class="border-t border-line"><th scope="row" class="py-2 pr-4 font-medium">{{ $budget->name }}</th><td class="py-2 text-right">{{ \App\Support\Money::format($budget->budgeted) }}</td><td class="py-2 text-right">{{ \App\Support\Money::format($budget->realized) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            </section>
        </div>

        <section aria-labelledby="budgets-summary-title">
            <h2 id="budgets-summary-title" class="mb-4 text-xl font-semibold">Your budgets</h2>
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($budgets as $budget)
                    <li class="min-w-0">
                        <a href="{{ route('budgets.show', ['id' => $budget->id, 'month' => $month->format('Y-m')]) }}" class="card flex h-full flex-col gap-4 hover:bg-surface-alt" aria-label="View {{ $budget->name }} for {{ $month->format('F Y') }}">
                            <div class="flex items-start justify-between gap-3">
                                <h3 class="min-w-0 break-words text-lg font-semibold text-primary">{{ $budget->name }}</h3>
                                <span aria-hidden="true" class="text-primary">→</span>
                            </div>
                            <div>
                                <p class="text-sm text-muted">Envelope balance</p>
                                <p class="mt-1 text-2xl font-bold {{ $budget->total < 0 ? 'text-danger' : 'text-success' }}">{{ \App\Support\Money::format($budget->total) }}</p>
                            </div>
                            <dl class="mt-auto grid grid-cols-2 gap-3 text-sm">
                                <div><dt class="text-muted">Budgeted</dt><dd class="mt-1 font-medium">{{ \App\Support\Money::format($budget->budgeted) }}</dd></div>
                                <div><dt class="text-muted">Spent (net)</dt><dd class="mt-1 font-medium">{{ \App\Support\Money::format($budget->realized) }}</dd></div>
                            </dl>
                            <p class="text-sm text-muted">{{ $budget->net_borrowed >= 0 ? 'Lent' : 'Borrowed' }} {{ \App\Support\Money::format(abs($budget->net_borrowed)) }} overall</p>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
