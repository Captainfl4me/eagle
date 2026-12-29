@extends('layouts.app')

@section('title', __('legal.title'))

@section('content')
    <div class="mx-auto max-w-3xl space-y-8">
        <h1 class="page-title">{{ __('legal.heading') }}</h1>

        <section class="card space-y-3">
            <h2 class="text-lg font-semibold">{{ __('legal.editor_title') }}</h2>
            <p class="text-sm leading-relaxed text-muted">{{ __('legal.editor_text') }}</p>
            <p class="text-sm">
                <span class="font-medium text-text">{{ __('legal.editor_contact_label') }} :</span>
                <a href="mailto:Nicolas.thierry.perso@gmail.com" class="link">Nicolas.thierry.perso@gmail.com</a>
            </p>
        </section>

        <section class="card space-y-3">
            <h2 class="text-lg font-semibold">{{ __('legal.hosting_title') }}</h2>
            <p class="text-sm leading-relaxed text-muted">{{ __('legal.hosting_text', ['app' => config('app.name', 'Eagle Budget')]) }}</p>
        </section>

        <section class="card space-y-3">
            <h2 class="text-lg font-semibold">{{ __('legal.ip_title') }}</h2>
            <p class="text-sm leading-relaxed text-muted">{{ __('legal.ip_text', ['app' => config('app.name', 'Eagle Budget')]) }}</p>
            <p>
                <a href="https://github.com/Captainfl4me/eagle" target="_blank" rel="noopener" class="link">{{ __('legal.ip_link') }}</a>
            </p>
        </section>
    </div>
@endsection
