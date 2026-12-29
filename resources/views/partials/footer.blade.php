<footer class="border-t border-line bg-surface-alt">
    <div class="mx-auto flex w-full max-w-6xl flex-col items-center gap-2 px-4 py-4 text-sm text-muted sm:flex-row sm:justify-between sm:px-6 lg:px-8">
        <p>© {{ date('Y') }} {{ config('app.name', 'Eagle Budget') }} · v{{ config('app.version') }}</p>
        <nav aria-label="{{ __('common.footer.nav_label') }}" class="flex items-center gap-4">
            <a href="{{ route('about') }}" class="rounded-sm font-medium hover:text-text hover:underline hover:underline-offset-4">{{ __('common.footer.about') }}</a>
            <a href="{{ route('legal') }}" class="rounded-sm font-medium hover:text-text hover:underline hover:underline-offset-4">{{ __('common.footer.legal') }}</a>
            <a href="{{ route('privacy') }}" class="rounded-sm font-medium hover:text-text hover:underline hover:underline-offset-4">{{ __('common.footer.privacy') }}</a>
        </nav>
    </div>
</footer>
