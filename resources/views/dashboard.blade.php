@extends('layouts.app')

@section('title', __('dashboard.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('dashboard.title') }}</h1>
            <p class="help">{{ __('dashboard.subtitle', ['month' => $month->translatedFormat('F Y')]) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('budgets.create') }}" class="btn-secondary">{{ __('dashboard.create_budget') }}</a>
            @if ($budgets->isNotEmpty())
                <a href="{{ route('transactions.index', ['month' => $month->format('Y-m')]) }}" class="btn-primary">{{ __('dashboard.add_transaction') }}</a>
            @endif
        </div>
    </div>

    <nav aria-label="{{ __('dashboard.month_nav.label') }}" class="mb-6 flex max-w-xl flex-wrap items-center gap-2">
        <a href="{{ url('/').'?month='.$previousMonth }}" class="btn-secondary px-3" aria-label="{{ __('common.actions.previous_month') }}">←</a>
        <form method="GET" action="{{ url('/') }}" class="order-3 flex w-full min-w-0 items-end justify-center gap-2 sm:order-0 sm:w-auto sm:flex-1">
            <div class="min-w-0 flex-1 sm:flex-none">
                <label for="dashboard-month" class="sr-only">{{ __('dashboard.month_nav.input_label') }}</label>
                <input type="month" name="month" id="dashboard-month" value="{{ $month->format('Y-m') }}" required class="input sm:w-auto">
            </div>
            <button type="submit" class="btn-secondary">{{ __('common.actions.go') }}</button>
        </form>
        <a href="{{ url('/').'?month='.$nextMonth }}" class="btn-secondary ml-auto px-3 sm:ml-0" aria-label="{{ __('common.actions.next_month') }}">→</a>
    </nav>

    @if ($alerts->isNotEmpty())
        <div class="alert alert-error mb-6" role="alert">
            <h2 class="font-semibold">{{ __('dashboard.alert.title') }}</h2>
            <p class="mt-1">{{ __('dashboard.alert.text') }}</p>
            <ul class="mt-3 space-y-2">
                @foreach ($alerts as $budget)
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-danger/30 p-3">
                        <div>
                            <a href="{{ route('budgets.show', ['id' => $budget->id, 'month' => $budget->negative_months->first()->format('Y-m')]) }}" class="link font-semibold">{{ $budget->name }}</a>
                            <span class="text-sm">— {{ $budget->negative_months->map(fn ($m) => $m->translatedFormat('F Y'))->implode(', ') }}</span>
                        </div>
                        <a href="{{ route('budgets.show', ['id' => $budget->id, 'month' => $budget->negative_months->first()->format('Y-m')]) }}#transfer" class="btn-secondary">{{ __('dashboard.alert.resolve') }}</a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($budgets->isEmpty())
        <div class="card py-12 text-center">
            <h2 class="text-xl font-semibold">{{ __('dashboard.empty.title') }}</h2>
            <p class="mx-auto mt-3 max-w-lg leading-relaxed text-muted">{{ __('dashboard.empty.text') }}</p>
            <a href="{{ route('budgets.create') }}" class="btn-primary mt-6">{{ __('dashboard.empty.cta') }}</a>
        </div>
    @else
        <section aria-label="{{ __('dashboard.summary.label') }}" class="mb-6 grid gap-4 sm:grid-cols-3">
            <div class="card">
                <h2 class="text-sm font-medium text-muted">{{ __('dashboard.summary.envelope') }}</h2>
                <p class="mt-2 text-2xl font-bold {{ $totals['envelope'] < 0 ? 'text-danger' : 'text-success' }}">{{ \App\Support\Money::format($totals['envelope']) }}</p>
            </div>
            <div class="card">
                <h2 class="text-sm font-medium text-muted">{{ __('dashboard.summary.budgeted') }}</h2>
                <p class="mt-2 text-2xl font-bold">{{ \App\Support\Money::format($totals['budgeted']) }}</p>
            </div>
            <div class="card">
                <h2 class="text-sm font-medium text-muted">{{ __('dashboard.summary.spent') }}</h2>
                <p class="mt-2 text-2xl font-bold">{{ \App\Support\Money::format($totals['realized']) }}</p>
            </div>
        </section>

        <div class="mb-8 grid gap-6 lg:grid-cols-2">
            <section aria-labelledby="envelope-chart-title" class="card">
                <h2 id="envelope-chart-title" class="text-lg font-semibold">{{ __('dashboard.envelope_chart.title') }}</h2>
                <p class="help">{{ __('dashboard.envelope_chart.help') }}</p>
                <div class="chart-container mt-4">
                    <canvas id="envelope-chart" role="img" aria-label="{{ __('dashboard.envelope_chart.canvas_label', ['month' => $month->translatedFormat('F Y')]) }}" data-labels='@json($envelope['labels'])' data-values='@json($envelope['values'])' data-dataset-label="{{ __('dashboard.envelope_chart.dataset_label') }}">{{ __('dashboard.envelope_chart.canvas_fallback') }}</canvas>
                </div>
                <details class="mt-4">
                    <summary class="link disclosure-summary text-sm">{{ __('dashboard.envelope_chart.table_toggle') }}</summary>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <caption class="sr-only">{{ __('dashboard.envelope_chart.table_caption', ['month' => $month->translatedFormat('F Y')]) }}</caption>
                            <thead><tr><th scope="col" class="py-2 pr-4">{{ __('dashboard.table.budget') }}</th><th scope="col" class="py-2 text-right">{{ __('dashboard.table.balance') }}</th></tr></thead>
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
                <h2 id="cashflow-chart-title" class="text-lg font-semibold">{{ __('dashboard.cashflow_chart.title', ['month' => $cashflow['month']]) }}</h2>
                <p class="help">{{ __('dashboard.cashflow_chart.help') }}</p>
                <div class="chart-container mt-4">
                    <canvas id="cashflow-chart" role="img" aria-label="{{ __('dashboard.cashflow_chart.canvas_label', ['month' => $month->translatedFormat('F Y')]) }}" data-labels='@json($cashflow['labels'])' data-budgeted='@json($cashflow['budgeted'])' data-realized='@json($cashflow['realized'])' data-label-budgeted="{{ __('dashboard.cashflow_chart.budgeted_label') }}" data-label-spent="{{ __('dashboard.cashflow_chart.spent_label') }}">{{ __('dashboard.cashflow_chart.canvas_fallback') }}</canvas>
                </div>
                <details class="mt-4">
                    <summary class="link disclosure-summary text-sm">{{ __('dashboard.cashflow_chart.table_toggle') }}</summary>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <caption class="sr-only">{{ __('dashboard.cashflow_chart.table_caption', ['month' => $month->translatedFormat('F Y')]) }}</caption>
                            <thead><tr><th scope="col" class="py-2 pr-4">{{ __('dashboard.table.budget') }}</th><th scope="col" class="py-2 text-right">{{ __('dashboard.table.budgeted') }}</th><th scope="col" class="py-2 text-right">{{ __('dashboard.table.spent') }}</th></tr></thead>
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
            <h2 id="budgets-summary-title" class="mb-4 text-xl font-semibold">{{ __('dashboard.budgets.title') }}</h2>
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($budgets as $budget)
                    <li class="min-w-0">
                        <a href="{{ route('budgets.show', ['id' => $budget->id, 'month' => $month->format('Y-m')]) }}" class="card flex h-full flex-col gap-4 hover:bg-surface-alt" aria-label="{{ __('dashboard.budgets.view_label', ['name' => $budget->name, 'month' => $month->translatedFormat('F Y')]) }}">
                            <div class="flex items-start justify-between gap-3">
                                <h3 class="min-w-0 break-words text-lg font-semibold text-primary">{{ $budget->name }}</h3>
                                <span aria-hidden="true" class="text-primary">→</span>
                            </div>
                            <div>
                                <p class="text-sm text-muted">{{ __('dashboard.budgets.envelope') }}</p>
                                <p class="mt-1 text-2xl font-bold {{ $budget->total < 0 ? 'text-danger' : 'text-success' }}">{{ \App\Support\Money::format($budget->total) }}</p>
                            </div>
                            <dl class="mt-auto grid grid-cols-2 gap-3 text-sm">
                                <div><dt class="text-muted">{{ __('dashboard.table.budgeted') }}</dt><dd class="mt-1 font-medium">{{ \App\Support\Money::format($budget->budgeted) }}</dd></div>
                                <div><dt class="text-muted">{{ __('dashboard.table.spent') }}</dt><dd class="mt-1 font-medium">{{ \App\Support\Money::format($budget->realized) }}</dd></div>
                            </dl>
                            <p class="text-sm text-muted">{{ $budget->net_borrowed >= 0 ? __('common.misc.lent') : __('common.misc.borrowed') }} {{ \App\Support\Money::format(abs($budget->net_borrowed)) }} {{ __('dashboard.budgets.overall') }}</p>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
