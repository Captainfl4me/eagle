@extends('layouts.app')

@section('title', __('transactions.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('transactions.title') }}</h1>
            <p class="help">{{ __('transactions.subtitle') }}</p>
        </div>
        <div class="flex flex-wrap gap-2 self-start sm:self-auto">
            <a href="{{ route('planned-transactions.index') }}" class="btn-secondary">{{ __('transactions.plan_ahead') }}</a>
            @if ($budgets->isNotEmpty())
                <button type="button" data-modal-open="add-transaction-modal" class="btn-primary" aria-haspopup="dialog">{{ __('transactions.add_transaction') }}</button>
            @endif
        </div>
    </div>

    <nav aria-label="{{ __('transactions.months_label') }}" class="mb-6 grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-2">
        <a href="{{ route('transactions.index', array_filter(['month' => $prevMonth, 'filter' => $uncategorizedOnly ? 'uncategorized' : null, 'budget' => $budgetFilter?->id])) }}" class="btn-secondary px-3" aria-label="{{ __('common.actions.previous_month') }}, {{ \Carbon\Carbon::parse($prevMonth.'-01')->translatedFormat('F Y') }}">← <span class="sm:sr-only lg:not-sr-only">{{ \Carbon\Carbon::parse($prevMonth.'-01')->translatedFormat('M Y') }}</span></a>
        <h2 class="text-center text-lg font-semibold">{{ \Carbon\Carbon::parse($month.'-01')->translatedFormat('F Y') }}</h2>
        <a href="{{ route('transactions.index', array_filter(['month' => $nextMonth, 'filter' => $uncategorizedOnly ? 'uncategorized' : null, 'budget' => $budgetFilter?->id])) }}" class="btn-secondary px-3" aria-label="{{ __('common.actions.next_month') }}, {{ \Carbon\Carbon::parse($nextMonth.'-01')->translatedFormat('F Y') }}"><span class="sm:sr-only lg:not-sr-only">{{ \Carbon\Carbon::parse($nextMonth.'-01')->translatedFormat('M Y') }}</span> →</a>
    </nav>

    <section aria-label="{{ __('transactions.filters.label') }}" class="card mb-6 space-y-4">
        <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('transactions.filters.categorization_label') }}">
            <a href="{{ route('transactions.index', ['month' => $month]) }}" @if (! $uncategorizedOnly && ! $budgetFilter) aria-current="true" @endif class="btn-secondary @if (! $uncategorizedOnly && ! $budgetFilter) border-primary bg-primary text-primary-text @endif">{{ __('transactions.filters.all') }}</a>
            <a href="{{ route('transactions.index', ['month' => $month, 'filter' => 'uncategorized']) }}" @if ($uncategorizedOnly) aria-current="true" @endif class="btn-secondary @if ($uncategorizedOnly) border-primary bg-primary text-primary-text @endif">{{ __('transactions.filters.uncategorized_only') }}</a>
        </div>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <form method="GET" action="{{ route('transactions.index') }}" class="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row sm:items-end">
                <input type="hidden" name="month" value="{{ $month }}">
                <div class="min-w-0 flex-1">
                    <label for="budget-filter" class="label">{{ __('common.labels.budget') }}</label>
                    <select name="budget" id="budget-filter" data-autosubmit class="input">
                        <option value="" @selected(! $budgetFilter)>{{ __('common.labels.all_budgets') }}</option>
                        @foreach ($budgets as $b)
                            <option value="{{ $b->id }}" @selected($budgetFilter?->id === $b->id)>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn-secondary">{{ __('common.actions.filter') }}</button>
            </form>
            <a href="{{ route('category-rules.index') }}" class="link self-start text-sm sm:self-auto">{{ __('transactions.filters.rules_link') }}</a>
        </div>
        @if ($uncategorizedOnly || $budgetFilter)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3 text-sm">
                <p class="text-muted">{{ __('transactions.filters.active') }} <strong class="text-text">{{ $budgetFilter?->name ?? __('transactions.filters.uncategorized_only') }}</strong></p>
                <a href="{{ route('transactions.index', ['month' => $month]) }}" class="link">{{ __('transactions.filters.reset') }}</a>
            </div>
        @endif
    </section>

    @if ($budgets->isEmpty())
        <div class="card py-10 text-center">
            <h2 class="text-lg font-semibold">{{ __('transactions.empty_budgets.title') }}</h2>
            <p class="mt-2 text-muted">{{ __('transactions.empty_budgets.text') }}</p>
            <a href="{{ route('budgets.create') }}" class="btn-primary mt-5">{{ __('transactions.empty_budgets.cta') }}</a>
        </div>
    @elseif ($transactions->isEmpty())
        <div class="card py-10 text-center">
            <h2 class="text-lg font-semibold">{{ $uncategorizedOnly ? __('transactions.empty.none_uncategorized') : __('transactions.empty.none') }} {{ __('transactions.empty.for_month', ['month' => \Carbon\Carbon::parse($month.'-01')->translatedFormat('F Y')]) }}</h2>
            <p class="mt-2 text-muted">{{ $uncategorizedOnly || $budgetFilter ? __('transactions.empty.try_other') : __('transactions.empty.add_first') }}</p>
            <div class="mt-5 flex flex-wrap justify-center gap-3">
                @if ($uncategorizedOnly || $budgetFilter)
                    <a href="{{ route('transactions.index', ['month' => $month]) }}" class="btn-secondary">{{ __('transactions.filters.reset') }}</a>
                @else
                    <button type="button" data-modal-open="add-transaction-modal" class="btn-primary" aria-haspopup="dialog">{{ __('transactions.add_transaction') }}</button>
                @endif
            </div>
        </div>
    @else
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-muted" aria-live="polite">{{ trans_choice('transactions.list.shown', $transactions->count(), ['count' => $transactions->count()]) }}</p>
            <div class="rounded-lg border border-line bg-surface-alt px-4 py-2 text-sm">
                <span class="font-medium">{{ __('transactions.list.net_total') }}</span>
                <strong class="ml-3 {{ $total < 0 ? 'text-danger' : ($total > 0 ? 'text-success' : '') }}">{{ \App\Support\Money::format($total, true) }}</strong>
            </div>
        </div>

        <ul class="space-y-4">
            @foreach ($transactions as $t)
                @php($isOldInput = old('transaction_id') == $t->id)
                <li class="card" id="transaction-{{ $t->id }}">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <h2 class="break-words font-semibold">{{ $t->description ?: ($t->budget?->name ?? __('transactions.list.uncategorized_transaction')) }}</h2>
                            <p class="mt-1 text-sm text-muted">{{ $t->date->translatedFormat(__('common.date_format')) }} · {{ $t->budget?->name ?? __('common.labels.uncategorized') }}</p>
                            @if ($t->bank_account_id)
                                <span class="badge mt-2">{{ __('common.misc.synced') }}</span>
                            @endif
                            @if ($t->planned_date)
                                <a href="{{ route('planned-transactions.index', ['status' => 'completed']) }}" class="badge mt-2 border-primary/40 text-primary">{{ __('transactions.list.confirmed_plan') }}</a>
                            @endif
                            @if ($t->matchedPlans->isNotEmpty())
                                <a href="{{ route('planned-transactions.index', ['status' => 'completed']) }}" class="badge mt-2 border-primary/40 text-primary">{{ __('transactions.list.linked_plan') }}</a>
                            @endif
                        </div>
                        <p class="shrink-0 text-lg {{ $t->is_credit ? 'amount-positive' : 'amount-negative' }}">{{ $t->is_credit ? \App\Support\Money::format($t->amount, true) : \App\Support\Money::format(-$t->amount) }}</p>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-line pt-3">
                        <details class="min-w-0 flex-1" @if ($isOldInput && $errors->any()) open @endif>
                            <summary class="btn-secondary disclosure-summary w-full sm:w-auto">{{ __('common.actions.edit') }}</summary>
                            <form method="POST" action="{{ route('transactions.update', $t->id) }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="transaction_id" value="{{ $t->id }}">
                                @if ($uncategorizedOnly)
                                    <input type="hidden" name="filter" value="uncategorized">
                                @endif
                                @if ($budgetFilter)
                                    <input type="hidden" name="budget" value="{{ $budgetFilter->id }}">
                                @endif
                                <div>
                                    <label for="edit-budget-{{ $t->id }}" class="label">{{ __('common.labels.budget') }}</label>
                                    <select name="budget_id" id="edit-budget-{{ $t->id }}" class="input">
                                        <option value="" @selected(($isOldInput ? old('budget_id') : $t->budget_id) === null)>{{ __('common.labels.uncategorized') }}</option>
                                        @foreach ($budgets as $budget)
                                            <option value="{{ $budget->id }}" @selected(($isOldInput ? old('budget_id') : $t->budget_id) == $budget->id)>{{ $budget->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="edit-amount-{{ $t->id }}" class="label">{{ __('transactions.form.amount', ['currency' => config('app.currency')]) }}</label>
                                    <input type="number" step="0.01" min="0.01" inputmode="decimal" name="amount" id="edit-amount-{{ $t->id }}" value="{{ $isOldInput ? old('amount') : number_format((float) $t->amount, 2, '.', '') }}" required class="input">
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="edit-description-{{ $t->id }}" class="label">{{ __('common.labels.description') }}</label>
                                    <input type="text" name="description" id="edit-description-{{ $t->id }}" value="{{ $isOldInput ? old('description') : $t->description }}" maxlength="255" class="input">
                                </div>
                                <div class="sm:col-span-2">
                                    <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('common.actions.save_changes') }}</button>
                                </div>
                            </form>
                        </details>
                        <form method="POST" action="{{ route('transactions.destroy', $t->id) }}" data-confirm="{{ $t->matchedPlans->isNotEmpty() ? __('transactions.list.delete_confirm_linked') : __('transactions.list.delete_confirm') }}">
                            @csrf
                            @method('DELETE')
                            @if ($uncategorizedOnly)
                                <input type="hidden" name="filter" value="uncategorized">
                            @endif
                            @if ($budgetFilter)
                                <input type="hidden" name="budget" value="{{ $budgetFilter->id }}">
                            @endif
                            <button type="submit" class="btn-ghost text-danger">{{ __('common.actions.delete') }}</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($budgets->isNotEmpty())
        <dialog id="add-transaction-modal" data-modal @if ($errors->hasBag('storeTransaction')) open @endif aria-labelledby="add-transaction-title" class="modal">
            <div class="p-5 sm:p-6">
                <div class="flex items-center justify-between gap-4">
                    <h2 id="add-transaction-title" class="text-xl font-semibold">{{ __('transactions.add_transaction') }}</h2>
                    <button type="button" data-modal-close aria-label="{{ __('transactions.form.close_label') }}" class="btn-ghost -mr-2 -mt-2 px-3">×</button>
                </div>

                @if ($errors->hasBag('storeTransaction'))
                    <div class="alert alert-error mt-4">
                        <ul class="list-inside list-disc space-y-1">
                            @foreach ($errors->getBag('storeTransaction')->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('transactions.store', ['month' => $month]) }}" class="mt-5 space-y-4">
                    @csrf
                    <div>
                        <label for="add-transaction-budget" class="label">{{ __('common.labels.budget_category') }}</label>
                        <select name="budget_id" id="add-transaction-budget" required data-initial-focus class="input">
                            @foreach ($budgets as $budget)
                                <option value="{{ $budget->id }}" @selected(old('budget_id') == $budget->id)>{{ $budget->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="add-transaction-date" class="label">{{ __('common.labels.date') }}</label>
                            <input type="date" name="date" id="add-transaction-date" value="{{ old('date', $month.'-01') }}" required min="{{ $month }}-01" max="{{ \Carbon\Carbon::parse($month.'-01')->endOfMonth()->format('Y-m-d') }}" class="input">
                        </div>
                        <div>
                            <label for="add-transaction-amount" class="label">{{ __('transactions.form.amount', ['currency' => config('app.currency')]) }}</label>
                            <input type="number" step="0.01" min="0.01" inputmode="decimal" name="amount" id="add-transaction-amount" value="{{ old('amount') }}" required class="input">
                        </div>
                    </div>
                    <div>
                        <label for="add-transaction-description" class="label">{{ __('common.labels.description') }}</label>
                        <input type="text" name="description" id="add-transaction-description" value="{{ old('description') }}" maxlength="255" class="input">
                    </div>
                    <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button" data-modal-close class="btn-secondary">{{ __('common.actions.cancel') }}</button>
                        <button type="submit" class="btn-primary">{{ __('transactions.add_transaction') }}</button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('js/modal.js') }}" defer></script>
    <script src="{{ asset('js/autosubmit.js') }}" defer></script>
@endpush
