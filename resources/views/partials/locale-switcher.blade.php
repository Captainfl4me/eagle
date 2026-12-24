@php
    $currentLocale = app()->getLocale();
    $linkClass = $linkClass ?? 'nav-link';
    $activeClass = $activeClass ?? 'nav-link-active';
@endphp
<nav aria-label="{{ __('common.language.label') }}" class="flex items-center gap-1">
    @foreach (\App\Http\Middleware\SetLocale::SUPPORTED_LOCALES as $locale)
        @if ($locale === $currentLocale)
            <span aria-current="true" class="{{ $linkClass }} {{ $activeClass }} px-2">{{ strtoupper($locale) }}</span>
        @else
            <a href="{{ route('locale.switch', ['locale' => $locale, 'redirect' => request()->getRequestUri()]) }}" class="{{ $linkClass }} px-2" hreflang="{{ $locale }}" aria-label="{{ __('common.language.switch_to', ['language' => __('common.language.'.$locale)]) }}">{{ strtoupper($locale) }}</a>
        @endif
    @endforeach
</nav>
