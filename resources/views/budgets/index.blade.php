@extends('layouts.app')

@section('title', __('budgets.index.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('budgets.index.heading') }}</h1>
            <p class="help">{{ __('budgets.index.subtitle') }}</p>
        </div>
        <a href="{{ route('budgets.create') }}" class="btn-primary self-start sm:self-auto">{{ __('budgets.index.create') }}</a>
    </div>

    @if ($budgets->isEmpty())
        <div class="card py-10 text-center">
            <h2 class="text-lg font-semibold">{{ __('budgets.index.empty_title') }}</h2>
            <p class="mx-auto mt-2 max-w-md text-muted">{{ __('budgets.index.empty_text') }}</p>
            <a href="{{ route('budgets.create') }}" class="btn-primary mt-5">{{ __('budgets.index.empty_cta') }}</a>
        </div>
    @else
        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($budgets as $budget)
                <li class="min-w-0">
                    <a href="{{ route('budgets.show', $budget->id) }}" class="card flex h-full flex-col gap-4 transition-colors hover:bg-surface-alt" aria-label="{{ __('budgets.index.view_label', ['name' => $budget->name]) }}">
                        <div class="flex items-start justify-between gap-3">
                            <h2 class="min-w-0 break-words text-lg font-semibold text-primary">{{ $budget->name }}</h2>
                            <span aria-hidden="true" class="text-primary">→</span>
                        </div>
                        <div>
                            <p class="text-sm text-muted">{{ __('budgets.index.envelope') }}</p>
                            <p class="mt-1 text-2xl font-bold {{ $budget->total < 0 ? 'text-danger' : 'text-success' }}">{{ \App\Support\Money::format($budget->total) }}</p>
                        </div>
                        <div class="mt-auto flex flex-wrap items-center justify-between gap-2 text-sm text-muted">
                            <span>{{ __('budgets.index.started', ['month' => $budget->start_month->translatedFormat('M Y')]) }}</span>
                            <span>{{ $budget->net_borrowed >= 0 ? __('common.misc.lent') : __('common.misc.borrowed') }} {{ \App\Support\Money::format(abs($budget->net_borrowed)) }}</span>
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
