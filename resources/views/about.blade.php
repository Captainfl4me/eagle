@extends('layouts.app')

@section('title', __('about.title'))

@section('content')
    <div class="mx-auto max-w-3xl space-y-8">
        <header class="space-y-3">
            <h1 class="page-title">{{ __('about.heading', ['app' => config('app.name', 'Eagle Budget')]) }}</h1>
            <p class="text-lg leading-relaxed text-muted">{{ __('about.intro', ['app' => config('app.name', 'Eagle Budget')]) }}</p>
        </header>

        <section class="card space-y-3">
            <h2 class="text-lg font-semibold">{{ __('about.features_title') }}</h2>
            <ul class="list-inside list-disc space-y-1.5 text-sm leading-relaxed text-muted">
                <li>{{ __('about.features.budgets') }}</li>
                <li>{{ __('about.features.transactions') }}</li>
                <li>{{ __('about.features.planning') }}</li>
                <li>{{ __('about.features.reallocations') }}</li>
                <li>{{ __('about.features.mcp') }}</li>
            </ul>
        </section>

        <section class="card space-y-3">
            <h2 class="text-lg font-semibold">{{ __('about.open_source_title') }}</h2>
            <p class="text-sm leading-relaxed text-muted">{{ __('about.open_source_text', ['app' => config('app.name', 'Eagle Budget')]) }}</p>
            <p>
                <a href="https://github.com/Captainfl4me/eagle" target="_blank" rel="noopener" class="link">{{ __('about.github_link') }}</a>
            </p>
            <p class="text-sm text-muted">{{ __('about.version', ['version' => config('app.version')]) }}</p>
        </section>
    </div>
@endsection
