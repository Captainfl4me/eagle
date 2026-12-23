@extends('layouts.app')

@section('title', 'Welcome')

@section('content')
    <section class="mx-auto max-w-4xl px-4 pb-12 pt-10 text-center sm:pt-16">
        <h1 class="text-4xl font-bold tracking-tight sm:text-5xl">Take control of your money with {{ config('app.name', 'Eagle Budget') }}</h1>
        <p class="mx-auto mt-6 max-w-2xl text-lg leading-relaxed text-muted">
            {{ config('app.name', 'Eagle Budget') }} is a personal budget manager based on the envelope method:
            create budgets, track budgeted vs spent amounts month by month, and move money
            between budgets when you need to.
        </p>
        <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
            <a href="{{ route('register') }}" class="btn-primary w-full sm:w-auto">Get started</a>
            <a href="{{ route('login') }}" class="btn-secondary w-full sm:w-auto">Log in</a>
        </div>
    </section>

    <section aria-labelledby="preview-title" class="mx-auto max-w-4xl px-4 pb-12">
        <div class="card">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h2 id="preview-title" class="text-lg font-semibold">Dashboard preview</h2>
                <span class="text-sm text-muted">Envelope &amp; cash flow</span>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2" aria-hidden="true">
                <div class="rounded-lg border border-line bg-surface-alt p-4">
                    <p class="mb-3 text-sm text-muted">Envelope allocation</p>
                    <div class="flex items-center gap-4">
                        <div class="preview-pie h-24 w-24 shrink-0 rounded-full"></div>
                        <ul class="space-y-1 text-sm">
                            <li class="flex items-center gap-2"><span class="inline-block h-3 w-3 rounded-sm bg-primary"></span><span>Groceries</span></li>
                            <li class="flex items-center gap-2"><span class="inline-block h-3 w-3 rounded-sm bg-secondary"></span><span>Rent</span></li>
                            <li class="flex items-center gap-2"><span class="inline-block h-3 w-3 rounded-sm bg-muted"></span><span>Savings</span></li>
                        </ul>
                    </div>
                </div>
                <div class="rounded-lg border border-line bg-surface-alt p-4">
                    <p class="mb-3 text-sm text-muted">Budgeted vs spent</p>
                    <div class="flex h-24 items-end gap-2">
                        <div class="h-[80%] w-8 rounded-t bg-primary"></div>
                        <div class="h-[60%] w-8 rounded-t bg-secondary"></div>
                        <div class="h-[90%] w-8 rounded-t bg-primary"></div>
                        <div class="h-[45%] w-8 rounded-t bg-secondary"></div>
                        <div class="h-[70%] w-8 rounded-t bg-primary"></div>
                        <div class="h-[65%] w-8 rounded-t bg-secondary"></div>
                    </div>
                </div>
            </div>
            <p class="sr-only">An illustrative preview of envelope allocation and monthly budgeted versus spent charts.</p>
        </div>
    </section>

    <section class="mx-auto grid max-w-4xl grid-cols-1 gap-6 px-4 pb-16 sm:grid-cols-3">
        <div class="card space-y-2">
            <h2 class="text-lg font-semibold">Budgets</h2>
            <p class="text-sm leading-relaxed text-muted">Create as many budgets as you need, each with its own starting month and envelope balance.</p>
        </div>
        <div class="card space-y-2">
            <h2 class="text-lg font-semibold">Monthly tracking</h2>
            <p class="text-sm leading-relaxed text-muted">Set budgeted amounts every month; spent amounts come from your categorized transactions. The running envelope is computed for you and alerts you when it dips below zero.</p>
        </div>
        <div class="card space-y-2">
            <h2 class="text-lg font-semibold">Reallocations</h2>
            <p class="text-sm leading-relaxed text-muted">Move money between your budgets month by month to keep every envelope positive.</p>
        </div>
    </section>
@endsection
