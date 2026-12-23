@extends('layouts.app')

@section('title', __('reallocations.title'))

@section('content')
    <a href="{{ route('budgets.show', $budget->id) }}" class="link text-sm">{{ __('reallocations.back', ['name' => $budget->name]) }}</a>
    <div class="page-header mt-4">
        <div>
            <h1 class="page-title">{{ __('reallocations.title') }}</h1>
            <p class="help">{{ __('reallocations.subtitle', ['name' => $budget->name]) }}</p>
        </div>
    </div>

    @if ($reallocations->isEmpty())
        <div class="card py-10 text-center">
            <h2 class="text-lg font-semibold">{{ __('reallocations.empty.title') }}</h2>
            <p class="mt-2 text-muted">{{ __('reallocations.empty.text') }}</p>
            <a href="{{ route('budgets.show', $budget->id) }}#transfer" class="btn-primary mt-5">{{ __('reallocations.empty.cta') }}</a>
        </div>
    @else
        <ul class="space-y-4">
            @foreach ($reallocations as $r)
                <li class="card">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="font-semibold">{{ $r->source->name }} → {{ $r->recipient->name }}</h2>
                            <p class="mt-1 text-sm text-muted">{{ $r->month->translatedFormat('F Y') }} · {{ $r->recipient_budget_id === $budget->id ? __('common.misc.in') : __('common.misc.out') }} {{ \App\Support\Money::format($r->amount) }}</p>
                        </div>
                        <form method="POST" action="{{ route('reallocations.destroy', [$budget->id, $r->id]) }}" data-confirm="{{ __('reallocations.delete_confirm') }}">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="month" value="{{ $r->month->format('Y-m') }}">
                            <button type="submit" class="btn-ghost text-danger">{{ __('common.actions.delete') }}</button>
                        </form>
                    </div>
                    <form method="POST" action="{{ route('reallocations.update', [$budget->id, $r->id]) }}" class="mt-4 flex flex-col gap-3 border-t border-line pt-4 sm:flex-row sm:items-end">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="month" value="{{ $r->month->format('Y-m') }}">
                        <div class="flex-1">
                            <label for="reallocation-amount-{{ $r->id }}" class="label">{{ __('reallocations.amount') }}</label>
                            <input type="number" step="0.01" min="0.01" inputmode="decimal" name="amount" id="reallocation-amount-{{ $r->id }}" value="{{ old('amount', (float) $r->amount) }}" required class="input">
                        </div>
                        <button type="submit" class="btn-secondary">{{ __('common.actions.save') }}</button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
