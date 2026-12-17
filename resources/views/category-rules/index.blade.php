<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'Laravel') }} - Categorization rules</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-background text-text flex min-h-screen flex-col">
    @include('partials.header')
        <div class="w-full max-w-lg mx-auto px-4 py-8 space-y-6">
            <h1 class="text-2xl font-bold text-center">Categorization rules</h1>
            <p class="text-sm text-muted text-center">
                Synced transactions are auto-categorized: the first rule whose keyword is contained in the transaction name (case-insensitive) wins.
                Example: keyword “super u” → Food.
            </p>

            @if (session('status'))
                <div class="p-3 text-sm bg-surface-alt text-text rounded">{{ session('status') }}</div>
            @endif

            @if ($errors->any())
                <div class="p-3 text-sm bg-surface-alt text-text rounded border border-line">
                    <ul class="space-y-1 list-disc list-inside text-red-600 dark:text-red-400">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <a href="{{ route('transactions.index') }}" class="block text-center text-sm text-primary hover:underline">&larr; Back to transactions</a>

            @if ($budgets->isEmpty())
                <p class="text-center text-muted">Create a budget first: rules file transactions into one of your budgets.</p>
            @else
                <!-- Add a rule -->
                <form method="POST" action="{{ route('category-rules.store') }}" class="space-y-3 p-4 border border-line rounded-lg bg-surface">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <label class="text-sm space-y-1">
                            <span class="text-muted">Keyword (contained in the name)</span>
                            <input type="text" name="pattern" value="{{ old('pattern') }}" maxlength="255" required
                                   class="w-full rounded-md border border-line bg-surface text-text shadow-sm text-sm @error('pattern') border-red-500 @enderror" />
                        </label>
                        <label class="text-sm space-y-1">
                            <span class="text-muted">Budget (category)</span>
                            <select name="budget_id" required
                                    class="w-full rounded-md border border-line bg-surface text-text shadow-sm text-sm @error('budget_id') border-red-500 @enderror">
                                @foreach ($budgets as $budget)
                                    <option value="{{ $budget->id }}" @selected(old('budget_id') == $budget->id)>{{ $budget->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <button type="submit" class="clickable w-full px-3 py-2 rounded-md bg-primary text-white text-sm font-medium hover:opacity-90">Add rule</button>
                </form>

                <!-- Rules list -->
                @if ($rules->isEmpty())
                    <p class="text-center text-muted">No rules yet.</p>
                @else
                    <ul class="space-y-2">
                        @foreach ($rules as $rule)
                            <li class="p-3 border border-line rounded-lg bg-surface">
                                <form method="POST" action="{{ route('category-rules.update', $rule->id) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <input type="text" name="pattern" value="{{ old('pattern', $rule->pattern) }}" maxlength="255" required aria-label="Keyword"
                                           class="flex-1 min-w-[8rem] rounded-md border border-line bg-surface text-text shadow-sm text-sm" />
                                    <select name="budget_id" aria-label="Budget"
                                            class="rounded-md border border-line bg-surface text-text shadow-sm text-sm">
                                        @foreach ($budgets as $budget)
                                            <option value="{{ $budget->id }}" @selected($rule->budget_id == $budget->id)>{{ $budget->name }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="clickable px-2 py-1 select-none text-sm text-primary hover:underline">Save</button>
                                </form>
                                <form method="POST" action="{{ route('category-rules.destroy', $rule->id) }}" data-confirm="Delete this rule? Existing transactions keep their category." class="mt-1 text-right">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="clickable px-2 py-1 select-none text-sm text-red-600 dark:text-red-400 hover:underline">Delete</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <!-- Retro-apply: rules normally apply at import time only -->
                <form method="POST" action="{{ route('category-rules.apply') }}" class="text-center">
                    @csrf
                    <button type="submit" class="clickable px-3 py-1.5 rounded-md border border-line bg-surface hover:bg-surface-alt text-sm">Apply rules to existing uncategorized transactions</button>
                </form>
            @endif
        </div>
    </body>
</html>
