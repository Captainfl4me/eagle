<header class="bg-gray-800 text-white">
    <div class="mx-auto flex w-full max-w-6xl flex-col gap-3 px-4 py-3 sm:px-6 md:flex-row md:items-center md:justify-between lg:px-8">
        <a href="{{ url('/') }}" class="flex select-none items-center gap-3 self-start rounded-lg font-semibold focus-visible:outline-focus">
            <img src="{{ asset('img/logo.svg') }}" alt="" class="h-10 w-10 rounded-lg bg-background p-0.5">
            <span class="whitespace-nowrap text-lg">{{ config('app.name', 'Eagle Budget') }}</span>
        </a>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <nav aria-label="{{ __('common.nav.label') }}" class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center">
                @auth
                    <a href="{{ url('/') }}" @if (request()->is('/')) aria-current="page" @endif class="nav-link @if (request()->is('/')) nav-link-active @endif">{{ __('common.nav.dashboard') }}</a>
                    <a href="{{ route('budgets.index') }}" @if (request()->is('budgets*')) aria-current="page" @endif class="nav-link @if (request()->is('budgets*')) nav-link-active @endif">{{ __('common.nav.budgets') }}</a>
                    <a href="{{ route('transactions.index') }}" @if (request()->is('transactions*') || request()->is('category-rules*')) aria-current="page" @endif class="nav-link @if (request()->is('transactions*') || request()->is('category-rules*')) nav-link-active @endif">{{ __('common.nav.transactions') }}</a>
                    <a href="{{ route('planned-transactions.index') }}" @if (request()->is('planned-transactions*')) aria-current="page" @endif class="nav-link @if (request()->is('planned-transactions*')) nav-link-active @endif">{{ __('common.nav.planned') }}</a>
                    <a href="{{ route('profile') }}" @if (request()->is('profile') || request()->is('bank-accounts*')) aria-current="page" @endif class="nav-link @if (request()->is('profile') || request()->is('bank-accounts*')) nav-link-active @endif">{{ __('common.nav.profile') }}</a>
                @else
                    <a href="{{ route('login') }}" class="nav-link">{{ __('common.nav.login') }}</a>
                    <a href="{{ route('register') }}" class="nav-link">{{ __('common.nav.register') }}</a>
                @endauth
            </nav>
            @include('partials.locale-switcher')
        </div>
    </div>
</header>
