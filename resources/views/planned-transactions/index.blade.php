@extends('layouts.app')

@section('title', __('planned.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('planned.title') }}</h1>
            <p class="help">{{ __('planned.subtitle') }}</p>
        </div>
        <a href="{{ route('transactions.index') }}" class="btn-secondary self-start sm:self-auto">{{ __('planned.view_actual') }}</a>
    </div>

    <div class="mb-6 flex items-start gap-3 rounded-xl border border-primary/30 bg-primary/5 p-4 text-sm" role="note">
        <span aria-hidden="true" class="font-bold text-primary">i</span>
        <p><strong class="font-semibold">{{ __('planned.note.strong') }}</strong> {{ __('planned.note.text') }}</p>
    </div>

    @if ($budgets->isEmpty())
        <div class="card py-10 text-center">
            <h2 class="text-lg font-semibold">{{ __('planned.empty_budgets.title') }}</h2>
            <p class="mt-2 text-muted">{{ __('planned.empty_budgets.text') }}</p>
            <a href="{{ route('budgets.create') }}" class="btn-primary mt-5">{{ __('planned.empty_budgets.cta') }}</a>
        </div>
    @else
        <div class="grid items-start gap-6 lg:grid-cols-[22rem_minmax(0,1fr)]">
            <section aria-labelledby="add-planned-title" class="card lg:sticky lg:top-6">
                <h2 id="add-planned-title" class="text-lg font-semibold">{{ __('planned.add.title') }}</h2>
                <p class="help mb-5">{{ __('planned.add.help') }}</p>
                @include('planned-transactions._form')
            </section>

            <div class="min-w-0">
                <form method="GET" action="{{ route('planned-transactions.index') }}" class="card mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="{{ __('planned.filters.label') }}">
                    <div>
                        <label for="filter-status" class="label">{{ __('planned.filters.status') }}</label>
                        <select name="status" id="filter-status" class="input">
                            <option value="all" @selected($status === 'all')>{{ __('planned.filters.all_statuses') }}</option>
                            <option value="pending" @selected($status === 'pending')>{{ __('planned.filters.pending') }}</option>
                            <option value="completed" @selected($status === 'completed')>{{ __('planned.filters.completed') }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="filter-type" class="label">{{ __('planned.filters.type') }}</label>
                        <select name="type" id="filter-type" class="input">
                            <option value="all" @selected($type === 'all')>{{ __('planned.filters.all_types') }}</option>
                            <option value="debit" @selected($type === 'debit')>{{ __('planned.types.debit') }}</option>
                            <option value="credit" @selected($type === 'credit')>{{ __('planned.types.credit') }}</option>
                            <option value="refund" @selected($type === 'refund')>{{ __('planned.types.refund') }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="filter-budget" class="label">{{ __('common.labels.budget') }}</label>
                        <select name="budget" id="filter-budget" class="input">
                            <option value="">{{ __('common.labels.all_budgets') }}</option>
                            @foreach ($budgets as $budget)
                                <option value="{{ $budget->id }}" @selected($budgetFilter?->id === $budget->id)>{{ $budget->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-end gap-2">
                        <button type="submit" class="btn-secondary flex-1">{{ __('planned.filters.apply') }}</button>
                        @if ($hasFilters)
                            <a href="{{ route('planned-transactions.index') }}" class="btn-ghost px-2" aria-label="{{ __('planned.filters.reset_label') }}">{{ __('planned.filters.reset') }}</a>
                        @endif
                    </div>
                </form>

                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-lg font-semibold">{{ __('planned.plan.title') }}</h2>
                    <p class="text-sm text-muted" aria-live="polite">{{ trans_choice('planned.plan.shown', $transactions->count(), ['count' => $transactions->count()]) }}</p>
                </div>

                @if ($transactions->isEmpty())
                    <div class="card py-10 text-center">
                        <h3 class="text-lg font-semibold">{{ $hasFilters ? __('planned.plan.empty_filtered') : __('planned.plan.empty') }}</h3>
                        <p class="mt-2 text-muted">{{ $hasFilters ? __('planned.plan.empty_filtered_help') : __('planned.plan.empty_help') }}</p>
                        @if ($hasFilters)
                            <a href="{{ route('planned-transactions.index') }}" class="btn-secondary mt-5">{{ __('planned.plan.reset_filters') }}</a>
                        @endif
                    </div>
                @else
                    @if ($pendingTransactions->isNotEmpty())
                        <section aria-labelledby="pending-movements-title" class="mb-8">
                            <div class="mb-3 flex items-center justify-between gap-3">
                                <h3 id="pending-movements-title" class="font-semibold">{{ __('planned.plan.needs_confirmation') }}</h3>
                                <span class="badge">{{ __('planned.plan.pending_count', ['count' => $pendingTransactions->count()]) }}</span>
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
                                <h3 id="completed-movements-title" class="font-semibold">{{ __('planned.plan.confirmed_title') }}</h3>
                                <span class="badge">{{ __('planned.plan.confirmed_count', ['count' => $completedTransactions->count()]) }}</span>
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
