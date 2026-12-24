@php
    $editing = isset($transaction);
    $prefix = $editing ? 'edit-'.$transaction->id : 'create';
    $bag = $editing ? 'updatePlannedTransaction' : 'storePlannedTransaction';
    $isOldForm = $errors->hasBag($bag) && (! $editing || old('transaction_id') == $transaction->id);
    $fieldValue = fn (string $key, $default = null) => $isOldForm ? old($key, $default) : $default;
    $hasError = fn (string $key) => $isOldForm && $errors->getBag($bag)->has($key);
    $selectedType = $fieldValue('transaction_type', $editing ? $transaction->transaction_type : \App\Models\Transaction::TYPE_DEBIT);
@endphp

<form method="POST" action="{{ $editing ? route('planned-transactions.update', $transaction->id) : route('planned-transactions.store') }}" class="space-y-4">
    @csrf
    @if ($editing)
        @method('PATCH')
        <input type="hidden" name="transaction_id" value="{{ $transaction->id }}">
    @endif
    @include('planned-transactions._filter-inputs')

    <fieldset>
        <legend class="label">{{ __('planned.form.type_legend') }}</legend>
        <div class="grid gap-2">
            @foreach ([
                \App\Models\Transaction::TYPE_DEBIT => [__('planned.types.debit'), __('planned.types.debit_description')],
                \App\Models\Transaction::TYPE_CREDIT => [__('planned.types.credit'), __('planned.types.credit_description')],
                \App\Models\Transaction::TYPE_REFUND => [__('planned.types.refund'), __('planned.types.refund_description')],
            ] as $value => [$label, $description])
                <label for="{{ $prefix }}-type-{{ $value }}" class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border border-line p-3 text-sm hover:bg-surface-alt">
                    <input type="radio" name="transaction_type" id="{{ $prefix }}-type-{{ $value }}" value="{{ $value }}" @checked($selectedType === $value) required class="h-4 w-4 shrink-0 accent-[var(--color-primary)]">
                    <span class="flex flex-wrap items-baseline gap-x-2">
                        <span class="font-medium">{{ $label }}</span>
                        <span class="text-xs text-muted">{{ $description }}</span>
                    </span>
                </label>
            @endforeach
        </div>
        @if ($isOldForm)
            @include('partials.field-error', ['field' => 'transaction_type', 'bag' => $bag, 'id' => $prefix.'-type-error'])
        @endif
    </fieldset>

    <div>
        <label for="{{ $prefix }}-description" class="label">{{ __('common.labels.description') }} <span class="font-normal text-muted">{{ __('common.labels.optional') }}</span></label>
        <input type="text" name="description" id="{{ $prefix }}-description" value="{{ $fieldValue('description', $editing ? $transaction->description : '') }}" maxlength="255" class="input" placeholder="{{ __('planned.form.description_placeholder') }}" @if ($hasError('description')) aria-describedby="{{ $prefix }}-description-error" aria-invalid="true" @endif>
        @if ($isOldForm)
            @include('partials.field-error', ['field' => 'description', 'bag' => $bag, 'id' => $prefix.'-description-error'])
        @endif
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="{{ $prefix }}-amount" class="label">{{ __('planned.form.amount', ['currency' => config('app.currency')]) }}</label>
            <input type="number" name="amount" id="{{ $prefix }}-amount" value="{{ $fieldValue('amount', $editing ? number_format((float) $transaction->amount, 2, '.', '') : '') }}" min="0.01" step="0.01" inputmode="decimal" required class="input" @if ($hasError('amount')) aria-describedby="{{ $prefix }}-amount-error" aria-invalid="true" @endif>
            @if ($isOldForm)
                @include('partials.field-error', ['field' => 'amount', 'bag' => $bag, 'id' => $prefix.'-amount-error'])
            @endif
        </div>
        <div>
            <label for="{{ $prefix }}-planned-date" class="label">{{ __('planned.form.planned_date') }}</label>
            <input type="date" name="planned_date" id="{{ $prefix }}-planned-date" value="{{ $fieldValue('planned_date', $editing ? $transaction->planned_date->format('Y-m-d') : now()->addDay()->toDateString()) }}" required class="input" @if ($hasError('planned_date')) aria-describedby="{{ $prefix }}-planned-date-error" aria-invalid="true" @endif>
            @if ($isOldForm)
                @include('partials.field-error', ['field' => 'planned_date', 'bag' => $bag, 'id' => $prefix.'-planned-date-error'])
            @endif
        </div>
    </div>
    <p class="help -mt-2">{{ __('planned.form.planned_date_help') }}</p>

    @if ($editing && $transaction->status === \App\Models\Transaction::STATUS_COMPLETED)
        <div>
            <label for="{{ $prefix }}-actual-date" class="label">{{ __('planned.form.actual_date') }}</label>
            <input type="date" name="actual_date" id="{{ $prefix }}-actual-date" value="{{ $fieldValue('actual_date', $transaction->actual_date?->format('Y-m-d') ?? $transaction->date->format('Y-m-d')) }}" required class="input" @if ($transaction->matched_transaction_id !== null) readonly aria-readonly="true" @endif @if ($hasError('actual_date')) aria-describedby="{{ $prefix }}-actual-date-error" aria-invalid="true" @endif>
            <p class="help">{{ $transaction->matched_transaction_id !== null ? __('planned.form.actual_date_matched_help') : __('planned.form.actual_date_help') }}</p>
            @if ($isOldForm)
                @include('partials.field-error', ['field' => 'actual_date', 'bag' => $bag, 'id' => $prefix.'-actual-date-error'])
            @endif
        </div>
    @endif

    <div>
        <label for="{{ $prefix }}-budget" class="label">{{ __('common.labels.budget_category') }}</label>
        <select name="budget_id" id="{{ $prefix }}-budget" required class="input" @if ($hasError('budget_id')) aria-describedby="{{ $prefix }}-budget-error" aria-invalid="true" @endif>
            <option value="" disabled @selected(! $fieldValue('budget_id', $editing ? $transaction->budget_id : null))>{{ __('common.labels.select_budget') }}</option>
            @foreach ($budgets as $budget)
                <option value="{{ $budget->id }}" @selected($fieldValue('budget_id', $editing ? $transaction->budget_id : null) == $budget->id)>{{ $budget->name }}</option>
            @endforeach
        </select>
        @if ($isOldForm)
            @include('partials.field-error', ['field' => 'budget_id', 'bag' => $bag, 'id' => $prefix.'-budget-error'])
        @endif
    </div>

    <button type="submit" class="btn-primary w-full">{{ $editing ? __('common.actions.save_changes') : __('planned.form.submit') }}</button>
</form>
