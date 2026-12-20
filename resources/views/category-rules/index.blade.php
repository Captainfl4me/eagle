@extends('layouts.app')

@section('title', 'Categorization rules')

@section('content')
    <a href="{{ route('transactions.index') }}" class="link text-sm">← Back to transactions</a>
    <div class="page-header mt-4">
        <div>
            <h1 class="page-title">Categorization rules</h1>
            <p class="help">Synced transactions are auto-categorized using the first rule whose keyword appears in the transaction name, case-insensitive.</p>
        </div>
    </div>

    @if ($budgets->isEmpty())
        <div class="card py-10 text-center">
            <h2 class="text-lg font-semibold">Create a budget first</h2>
            <p class="mt-2 text-muted">Rules file transactions into one of your budgets.</p>
            <a href="{{ route('budgets.create') }}" class="btn-primary mt-5">Create a budget</a>
        </div>
    @else
        <div class="grid items-start gap-6 lg:grid-cols-[20rem_minmax(0,1fr)]">
            <form method="POST" action="{{ route('category-rules.store') }}" class="card space-y-4">
                @csrf
                <h2 class="text-lg font-semibold">Add a rule</h2>
                <p class="help">Example: keyword “super u” → Food.</p>
                <div>
                    <label for="pattern" class="label">Keyword contained in the name</label>
                    <input type="text" name="pattern" id="pattern" value="{{ old('pattern') }}" maxlength="255" required class="input" @if ($errors->has('pattern')) aria-describedby="pattern-error" @endif aria-invalid="{{ $errors->has('pattern') ? 'true' : 'false' }}">
                    @include('partials.field-error', ['field' => 'pattern'])
                </div>
                <div>
                    <label for="budget_id" class="label">Budget (category)</label>
                    <select name="budget_id" id="budget_id" required class="input">
                        @foreach ($budgets as $budget)
                            <option value="{{ $budget->id }}" @selected(old('budget_id') == $budget->id)>{{ $budget->name }}</option>
                        @endforeach
                    </select>
                    @include('partials.field-error', ['field' => 'budget_id'])
                </div>
                <button type="submit" class="btn-primary w-full">Add rule</button>
            </form>

            <div class="min-w-0 space-y-6">
                <section aria-labelledby="rules-title">
                    <h2 id="rules-title" class="mb-4 text-lg font-semibold">Your rules</h2>
                    @if ($rules->isEmpty())
                        <div class="card text-muted">No rules yet.</div>
                    @else
                        <ul class="space-y-3">
                            @foreach ($rules as $rule)
                                <li class="card">
                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <h3 class="font-semibold">{{ $rule->pattern }}</h3>
                                            <p class="text-sm text-muted">→ {{ $rule->budget->name }}</p>
                                        </div>
                                        <form method="POST" action="{{ route('category-rules.destroy', $rule->id) }}" data-confirm="Delete this rule? Existing transactions keep their category.">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn-ghost text-danger">Delete</button>
                                        </form>
                                    </div>
                                    <details class="mt-3 border-t border-line pt-3">
                                        <summary class="btn-secondary disclosure-summary w-full sm:w-auto">Edit</summary>
                                        <form method="POST" action="{{ route('category-rules.update', $rule->id) }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                                            @csrf
                                            @method('PATCH')
                                            <div>
                                                <label for="rule-pattern-{{ $rule->id }}" class="label">Keyword</label>
                                                <input type="text" name="pattern" id="rule-pattern-{{ $rule->id }}" value="{{ old('pattern', $rule->pattern) }}" maxlength="255" required class="input">
                                            </div>
                                            <div>
                                                <label for="rule-budget-{{ $rule->id }}" class="label">Budget</label>
                                                <select name="budget_id" id="rule-budget-{{ $rule->id }}" class="input">
                                                    @foreach ($budgets as $budget)
                                                        <option value="{{ $budget->id }}" @selected($rule->budget_id == $budget->id)>{{ $budget->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="sm:col-span-2">
                                                <button type="submit" class="btn-primary">Save changes</button>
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
                    <h2 class="font-semibold">Apply rules to existing transactions</h2>
                    <p class="help">Rules normally apply at import time. This action updates existing uncategorized synced transactions.</p>
                    <button type="submit" class="btn-secondary mt-4">Apply rules to existing uncategorized transactions</button>
                </form>
            </div>
        </div>
    @endif
@endsection
