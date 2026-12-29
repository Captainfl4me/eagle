@extends('layouts.app')

@section('title', __('privacy.title'))

@section('content')
    <div class="mx-auto max-w-3xl space-y-8">
        <header class="space-y-3">
            <h1 class="page-title">{{ __('privacy.heading') }}</h1>
            <p class="text-lg leading-relaxed text-muted">{{ __('privacy.intro', ['app' => config('app.name', 'Eagle Budget')]) }}</p>
        </header>

        <section class="card space-y-3">
            <h2 class="text-lg font-semibold">{{ __('privacy.self_hosted_title') }}</h2>
            <p class="text-sm leading-relaxed text-muted">{{ __('privacy.self_hosted_text', ['app' => config('app.name', 'Eagle Budget')]) }}</p>
        </section>

        <section class="card space-y-3">
            <h2 class="text-lg font-semibold">{{ __('privacy.data_title') }}</h2>
            <p class="text-sm leading-relaxed text-muted">{{ __('privacy.data_text') }}</p>
            <ul class="list-inside list-disc space-y-1.5 text-sm leading-relaxed text-muted">
                <li>{{ __('privacy.data_items.account') }}</li>
                <li>{{ __('privacy.data_items.budgets') }}</li>
                <li>{{ __('privacy.data_items.transactions') }}</li>
                <li>{{ __('privacy.data_items.bank') }}</li>
            </ul>
        </section>

        <section class="card space-y-3">
            <h2 class="text-lg font-semibold">{{ __('privacy.third_party_title') }}</h2>
            <p class="text-sm leading-relaxed text-muted">{{ __('privacy.third_party_text') }}</p>
        </section>

        <section class="card space-y-3">
            <h2 class="text-lg font-semibold">{{ __('privacy.cookies_title') }}</h2>
            <p class="text-sm leading-relaxed text-muted">{{ __('privacy.cookies_text', ['app' => config('app.name', 'Eagle Budget')]) }}</p>
        </section>

        <section class="card space-y-3">
            <h2 class="text-lg font-semibold">{{ __('privacy.rights_title') }}</h2>
            <p class="text-sm leading-relaxed text-muted">{{ __('privacy.rights_text', ['email' => 'Nicolas.thierry.perso@gmail.com']) }}</p>
        </section>
    </div>
@endsection
