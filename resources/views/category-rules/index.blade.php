@extends('layouts.app')

@section('title', __('category_rules.title'))

@section('content')
    <a href="{{ route('transactions.index') }}" class="link text-sm">{{ __('category_rules.back') }}</a>
    <div class="page-header mt-4">
        <div>
            <h1 class="page-title">{{ __('category_rules.title') }}</h1>
            <p class="help">{{ __('category_rules.subtitle') }}</p>
        </div>
    </div>

    @if ($budgets->isEmpty())
        <div class="card py-10 text-center">
            <h2 class="text-lg font-semibold">{{ __('category_rules.empty_budgets.title') }}</h2>
            <p class="mt-2 text-muted">{{ __('category_rules.empty_budgets.text') }}</p>
            <a href="{{ route('budgets.create') }}" class="btn-primary mt-5">{{ __('category_rules.empty_budgets.cta') }}</a>
        </div>
    @else
        <div class="grid items-start gap-6 lg:grid-cols-[20rem_minmax(0,1fr)]">
            <form method="POST" action="{{ route('category-rules.store') }}" class="card space-y-4">
                @csrf
                <h2 class="text-lg font-semibold">{{ __('category_rules.add.title') }}</h2>
                <p class="help">{{ __('category_rules.add.help') }}</p>
                <div>
                    <label for="pattern" class="label">{{ __('category_rules.add.pattern') }}</label>
                    <input type="text" name="pattern" id="pattern" value="{{ old('pattern') }}" maxlength="255" required class="input" @if ($errors->has('pattern')) aria-describedby="pattern-error" @endif aria-invalid="{{ $errors->has('pattern') ? 'true' : 'false' }}">
                    @include('partials.field-error', ['field' => 'pattern'])
                </div>
                <div>
                    <label for="budget_id" class="label">{{ __('common.labels.budget_category') }}</label>
                    <select name="budget_id" id="budget_id" required class="input">
                        @foreach ($budgets as $budget)
                            <option value="{{ $budget->id }}" @selected(old('budget_id') == $budget->id)>{{ $budget->name }}</option>
                        @endforeach
                    </select>
                    @include('partials.field-error', ['field' => 'budget_id'])
                </div>
                <button type="submit" class="btn-primary w-full">{{ __('category_rules.add.submit') }}</button>
            </form>

            <div class="min-w-0 space-y-6">
                <section aria-labelledby="rules-title">
                    <h2 id="rules-title" class="mb-4 text-lg font-semibold">{{ __('category_rules.list.title') }}</h2>
                    @if ($rules->isEmpty())
                        <div class="card text-muted">{{ __('category_rules.list.empty') }}</div>
                    @else
                        <ul class="space-y-3">
                            @foreach ($rules as $rule)
                                <li class="card">
                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <h3 class="font-semibold">{{ $rule->pattern }}</h3>
                                            <p class="text-sm text-muted">→ {{ $rule->budget->name }}</p>
                                        </div>
                                        <form method="POST" action="{{ route('category-rules.destroy', $rule->id) }}" data-confirm="{{ __('category_rules.list.delete_confirm') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn-ghost text-danger">{{ __('common.actions.delete') }}</button>
                                        </form>
                                    </div>
                                    <details class="mt-3 border-t border-line pt-3">
                                        <summary class="btn-secondary disclosure-summary w-full sm:w-auto">{{ __('common.actions.edit') }}</summary>
                                        <form method="POST" action="{{ route('category-rules.update', $rule->id) }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                                            @csrf
                                            @method('PATCH')
                                            <div>
                                                <label for="rule-pattern-{{ $rule->id }}" class="label">{{ __('category_rules.list.pattern') }}</label>
                                                <input type="text" name="pattern" id="rule-pattern-{{ $rule->id }}" value="{{ old('pattern', $rule->pattern) }}" maxlength="255" required class="input">
                                            </div>
                                            <div>
                                                <label for="rule-budget-{{ $rule->id }}" class="label">{{ __('common.labels.budget') }}</label>
                                                <select name="budget_id" id="rule-budget-{{ $rule->id }}" class="input">
                                                    @foreach ($budgets as $budget)
                                                        <option value="{{ $budget->id }}" @selected($rule->budget_id == $budget->id)>{{ $budget->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="sm:col-span-2">
                                                <button type="submit" class="btn-primary">{{ __('common.actions.save_changes') }}</button>
                                            </div>
                                        </form>
                                    </details>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                <form method="POST" action="{{ route('category-rules.apply') }}" class="card">
                    @csrf
                    <h2 class="font-semibold">{{ __('category_rules.apply.title') }}</h2>
                    <p class="help">{{ __('category_rules.apply.help') }}</p>
                    <button type="submit" class="btn-secondary mt-4">{{ __('category_rules.apply.submit') }}</button>
                </form>
            </div>
        </div>
    @endif
@endsection
