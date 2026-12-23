@extends('layouts.app')

@section('title', $budget->name)

@section('content')
    @php
        $prevMonth = $currentMonth->copy()->subMonth();
        $nextMonth = $currentMonth->copy()->addMonth();
        $disablePrev = $prevMonth->lt($budget->start_month);
    @endphp

    <a href="{{ route('budgets.index') }}" class="link text-sm">{{ __('budgets.show.back') }}</a>
    <div class="page-header mt-4">
        <div class="min-w-0">
            <h1 class="page-title break-words">{{ $budget->name }}</h1>
            <p class="help">{{ __('budgets.show.started', ['month' => $budget->start_month->translatedFormat('F Y')]) }}</p>
        </div>
        <a href="{{ route('transactions.index', ['month' => $currentMonth->format('Y-m'), 'budget' => $budget->id]) }}" class="btn-primary self-start sm:self-auto">{{ __('budgets.show.view_transactions') }}</a>
    </div>

    @if ($negativeMonths->isNotEmpty())
        <div class="alert alert-error mb-6" role="alert">
            <h2 class="font-semibold">{{ __('budgets.show.alert.title') }}</h2>
            <p class="mt-1">{{ __('budgets.show.alert.text', ['months' => $negativeMonths->map(fn ($m) => $m->translatedFormat('F Y'))->implode(', ')]) }}</p>
            <a href="#transfer" class="link mt-2 inline-flex">{{ __('budgets.show.alert.resolve') }}</a>
        </div>
    @endif

    <section aria-label="{{ __('budgets.show.summary.label') }}" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card">
            <h2 class="text-sm font-medium text-muted">{{ __('budgets.show.summary.start_amount') }}</h2>
            <p class="mt-2 text-xl font-bold">{{ \App\Support\Money::format($budget->start_amount) }}</p>
        </div>
        <div class="card">
            <h2 class="text-sm font-medium text-muted">{{ __('budgets.show.summary.envelope') }}</h2>
            <p class="mt-2 text-xl font-bold {{ $totalAmount < 0 ? 'text-danger' : 'text-success' }}">{{ \App\Support\Money::format($totalAmount) }}</p>
        </div>
        <div class="card">
            <h2 class="text-sm font-medium text-muted">{{ __('budgets.show.summary.budgeted') }}</h2>
            <p class="mt-2 text-xl font-bold">{{ \App\Support\Money::format($budgetedDefault) }}</p>
        </div>
        <div class="card">
            <h2 class="text-sm font-medium text-muted">{{ __('budgets.show.summary.spent') }}</h2>
            <p class="mt-2 text-xl font-bold">{{ \App\Support\Money::format($realized) }}</p>
        </div>
    </section>

    <section aria-labelledby="month-navigation-title" class="card mt-6">
        <h2 id="month-navigation-title" class="sr-only">{{ __('budgets.show.month_nav.title') }}</h2>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-center">
            @if (!$disablePrev)
                <a href="{{ route('budgets.show', ['id' => $budget->id, 'month' => $prevMonth->format('Y-m')]) }}" class="btn-secondary" aria-label="{{ __('budgets.show.month_nav.previous_label', ['month' => $prevMonth->translatedFormat('F Y')]) }}">← <span class="sm:sr-only lg:not-sr-only">{{ $prevMonth->translatedFormat('M Y') }}</span></a>
            @else
                <span class="btn-secondary pointer-events-none opacity-40" aria-hidden="true">←</span>
            @endif
            <form method="GET" action="{{ route('budgets.show', $budget->id) }}" class="flex min-w-0 flex-1 flex-col gap-2 sm:max-w-md sm:flex-row sm:items-end">
                <div class="min-w-0 flex-1">
                    <label for="month" class="label">{{ __('budgets.show.month_nav.month') }}</label>
                    <input type="month" name="month" id="month" value="{{ $currentMonth->format('Y-m') }}" min="{{ $budget->start_month->format('Y-m') }}" required class="input" @if ($errors->has('month')) aria-describedby="month-error" @endif aria-invalid="{{ $errors->has('month') ? 'true' : 'false' }}">
                </div>
                <button type="submit" class="btn-secondary">{{ __('common.actions.go') }}</button>
            </form>
            <a href="{{ route('budgets.show', ['id' => $budget->id, 'month' => $nextMonth->format('Y-m')]) }}" class="btn-secondary" aria-label="{{ __('budgets.show.month_nav.next_label', ['month' => $nextMonth->translatedFormat('F Y')]) }}"><span class="sm:sr-only lg:not-sr-only">{{ $nextMonth->translatedFormat('M Y') }}</span> →</a>
        </div>
    </section>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            <section aria-labelledby="month-details-title" class="card">
                <h2 id="month-details-title" class="text-lg font-semibold">{{ __('budgets.show.details.title') }}</h2>
                <p class="help">{{ $currentMonth->translatedFormat('F Y') }}</p>
                <form method="POST" action="{{ route('budgets.updateMonth', $budget->id) }}" class="mt-5 space-y-5">
                    @csrf
                    <input type="hidden" name="month" value="{{ ($currentMonth ?? $budget->start_month)->toDateString() }}">
                    @include('partials.field-error', ['field' => 'month', 'id' => 'month-error'])
                    <div>
                        <label for="budgeted_amount" class="label">{{ __('budgets.show.details.budgeted_amount', ['currency' => config('app.currency')]) }}</label>
                        <input type="number" step="0.01" min="0" inputmode="decimal" name="budgeted_amount" value="{{ old('budgeted_amount', number_format($budgetedDefault, 2, '.', '')) }}" id="budgeted_amount" required class="input" @if ($errors->has('budgeted_amount')) aria-describedby="budgeted_amount-error" @endif aria-invalid="{{ $errors->has('budgeted_amount') ? 'true' : 'false' }}">
                        @include('partials.field-error', ['field' => 'budgeted_amount'])
                    </div>
                    <div>
                        <span class="label">{{ __('budgets.show.details.spent') }}</span>
                        <output class="block min-h-11 w-full rounded-lg border border-line bg-surface-alt px-3 py-2 text-muted" aria-live="polite">{{ \App\Support\Money::format($realized) }}</output>
                        @if ($monthRecord !== null)
                            <p class="help">{{ __('budgets.show.details.spent_help') }} <a href="{{ route('transactions.index', ['month' => $currentMonth->format('Y-m'), 'budget' => $budget->id]) }}" class="link">{{ __('budgets.show.details.categorize_link') }}</a>.</p>
                        @else
                            <p class="help">{{ __('budgets.show.details.spent_help_unset_before') }} <strong>{{ __('budgets.show.details.not_counted') }}</strong> {{ __('budgets.show.details.spent_help_unset_after') }}</p>
                        @endif
                    </div>
                    <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('budgets.show.details.save') }}</button>
                </form>
            </section>

            <section id="transfer" aria-labelledby="transfer-title" class="card scroll-mt-6">
                <h2 id="transfer-title" class="text-lg font-semibold">{{ __('budgets.show.transfer.title') }}</h2>
                <p class="help">{{ __('budgets.show.transfer.help', ['month' => $currentMonth->translatedFormat('F Y')]) }}</p>
                <form method="POST" action="{{ route('reallocations.store', $budget->id) }}" class="mt-5 space-y-5">
                    @csrf
                    <div>
                        <label for="recipient_budget" class="label">{{ __('budgets.show.transfer.recipient') }}</label>
                        <input type="text" id="recipient_budget" readonly value="{{ $budget->name }}" class="input bg-surface-alt text-muted">
                    </div>
                    <div>
                        <label for="source_budget_id" class="label">{{ __('budgets.show.transfer.source') }}</label>
                        <select name="source_budget_id" id="source_budget_id" required class="input" @if ($errors->has('source_budget_id')) aria-describedby="source_budget_id-error" @endif aria-invalid="{{ $errors->has('source_budget_id') ? 'true' : 'false' }}">
                            <option value="">{{ __('budgets.show.transfer.source_placeholder') }}</option>
                            @foreach ($selectorBudgets as $sb)
                                <option value="{{ $sb->id }}" @selected(old('source_budget_id') == $sb->id)>{{ __('budgets.show.transfer.source_option', ['name' => $sb->name, 'amount' => \App\Support\Money::format($sb->current_net)]) }}</option>
                            @endforeach
                        </select>
                        @include('partials.field-error', ['field' => 'source_budget_id'])
                    </div>
                    <div>
                        <span class="label">{{ __('budgets.show.transfer.month') }}</span>
                        <p class="text-sm text-muted">{{ $currentMonth->translatedFormat('F Y') }}</p>
                        <input type="hidden" name="month" value="{{ $currentMonth->format('Y-m') }}">
                    </div>
                    <div>
                        <label for="reallocation_amount" class="label">{{ __('budgets.show.transfer.amount', ['currency' => config('app.currency')]) }}</label>
                        <input type="number" step="0.01" min="0.01" inputmode="decimal" name="amount" id="reallocation_amount" value="{{ old('amount') }}" required class="input" @if ($errors->has('amount')) aria-describedby="reallocation_amount-error" @endif aria-invalid="{{ $errors->has('amount') ? 'true' : 'false' }}">
                        @include('partials.field-error', ['field' => 'amount', 'id' => 'reallocation_amount-error'])
                    </div>
                    <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('budgets.show.transfer.submit') }}</button>
                </form>
            </section>

            <section aria-labelledby="transfers-title" class="card">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="transfers-title" class="text-lg font-semibold">{{ __('budgets.show.transfers.title', ['month' => $currentMonth->translatedFormat('F Y')]) }}</h2>
                    <a href="{{ route('reallocations.index', $budget->id) }}" class="link text-sm">{{ __('budgets.show.transfers.view_all') }}</a>
                </div>
                @if ($reallocations->isEmpty())
                    <p class="mt-4 text-sm text-muted">{{ __('budgets.show.transfers.empty') }}</p>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach ($reallocations as $r)
                            <li class="rounded-lg border border-line p-3">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="font-medium">{{ $r->source->name }} → {{ $r->recipient->name }}</p>
                                        <p class="text-sm text-muted">{{ $r->month->translatedFormat('F Y') }} · {{ $r->recipient_budget_id === $budget->id ? __('common.misc.in') : __('common.misc.out') }} {{ \App\Support\Money::format($r->amount) }}</p>
                                    </div>
                                    <form method="POST" action="{{ route('reallocations.destroy', [$budget->id, $r->id]) }}" data-confirm="{{ __('budgets.show.transfers.delete_confirm') }}">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="month" value="{{ $currentMonth->format('Y-m') }}">
                                        <button type="submit" class="btn-ghost text-danger">{{ __('common.actions.delete') }}</button>
                                    </form>
                                </div>
                                <form method="POST" action="{{ route('reallocations.update', [$budget->id, $r->id]) }}" class="mt-3 flex flex-col gap-2 border-t border-line pt-3 sm:flex-row sm:items-end">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="month" value="{{ $currentMonth->format('Y-m') }}">
                                    <div class="flex-1">
                                        <label for="reallocation-amount-{{ $r->id }}" class="label">{{ __('budgets.show.transfers.amount') }}</label>
                                        <input type="number" step="0.01" min="0.01" inputmode="decimal" name="amount" id="reallocation-amount-{{ $r->id }}" value="{{ old('amount', (float) $r->amount) }}" required class="input">
                                    </div>
                                    <button type="submit" class="btn-secondary">{{ __('common.actions.save') }}</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="min-w-0 space-y-6 lg:sticky lg:top-6">
            <details class="card" @if ($errors->has('from_month') || $errors->has('to_month') || old('from_month') || old('to_month')) open @endif>
                <summary class="disclosure-summary text-lg font-semibold">{{ __('budgets.show.advanced.title') }}</summary>
                <form method="POST" action="{{ route('budgets.updateMonthsRange', $budget->id) }}" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <label for="from_month" class="label">{{ __('budgets.show.advanced.from_month') }}</label>
                        <input type="month" name="from_month" id="from_month" value="{{ old('from_month', $budget->start_month->format('Y-m')) }}" min="{{ $budget->start_month->format('Y-m') }}" required class="input">
                        @include('partials.field-error', ['field' => 'from_month'])
                    </div>
                    <div>
                        <label for="to_month" class="label">{{ __('budgets.show.advanced.to_month') }}</label>
                        <input type="month" name="to_month" id="to_month" value="{{ old('to_month', $currentMonth->format('Y-m')) }}" min="{{ $budget->start_month->format('Y-m') }}" required class="input">
                        @include('partials.field-error', ['field' => 'to_month'])
                    </div>
                    <div>
                        <label for="range_budgeted_amount" class="label">{{ __('budgets.show.advanced.budgeted_amount') }}</label>
                        <input type="number" step="0.01" min="0" inputmode="decimal" name="budgeted_amount" id="range_budgeted_amount" value="{{ old('budgeted_amount') }}" required class="input">
                        @include('partials.field-error', ['field' => 'budgeted_amount', 'id' => 'range_budgeted_amount-error'])
                    </div>
                    <p class="help">{{ __('budgets.show.advanced.help') }}</p>
                    <button type="submit" class="btn-primary w-full">{{ __('budgets.show.advanced.submit') }}</button>
                </form>
            </details>

            <details class="card border-danger/40">
                <summary class="disclosure-summary font-semibold text-danger">{{ __('budgets.show.danger.title') }}</summary>
                <div class="mt-4">
                    <h2 class="font-semibold">{{ __('budgets.show.danger.heading') }}</h2>
                    <p class="help">{{ __('budgets.show.danger.help') }}</p>
                    <form method="POST" action="{{ route('budgets.destroy', $budget) }}" data-confirm="{{ __('budgets.show.danger.confirm') }}" class="mt-4">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-danger w-full">{{ __('budgets.show.danger.submit') }}</button>
                    </form>
                </div>
            </details>
        </aside>
    </div>
@endsection
