@extends('layouts.app')

@section('title', __('bank_accounts.create.title'))

@section('content')
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('profile') }}" class="link text-sm">{{ __('bank_accounts.create.back') }}</a>
        <div class="page-header mt-4">
            <div>
                <h1 class="page-title">{{ __('bank_accounts.create.heading') }}</h1>
                <p class="help">{{ __('bank_accounts.create.subtitle_before') }} <a href="https://woob.dev" class="link">woob</a>{{ __('bank_accounts.create.subtitle_after') }}</p>
            </div>
        </div>

        <form method="POST" action="{{ route('bank-accounts.store') }}" class="card space-y-6" id="bank-account-form"
            data-i18n-backend-placeholder="{{ __('bank_accounts.js.backend_placeholder') }}"
            data-i18n-account-id-placeholder="{{ __('bank_accounts.js.account_id_placeholder') }}"
            data-i18n-contacting="{{ __('bank_accounts.js.contacting') }}"
            data-i18n-connection-failed="{{ __('bank_accounts.js.connection_failed') }}"
            data-i18n-connection-ok="{{ __('bank_accounts.js.connection_ok') }}"
            data-i18n-connection-ok-none="{{ __('bank_accounts.js.connection_ok_none') }}"
            data-i18n-enter-id-manually="{{ __('bank_accounts.js.enter_id_manually') }}"
            data-i18n-or="{{ __('bank_accounts.js.or') }}"
            data-i18n-instead="{{ __('bank_accounts.js.instead') }}">
            @csrf
            <input type="hidden" name="account_selection" id="account-selection" value="{{ old('account_selection') }}">

            <section aria-labelledby="bank-connection-title" class="space-y-5">
                <h2 id="bank-connection-title" class="text-lg font-semibold">{{ __('bank_accounts.create.connect_title') }}</h2>
                @php
                    $oldBackend = old('backend');
                    $oldBackend = is_string($oldBackend) ? $oldBackend : null;
                    $moduleNames = array_column($modules, 'name');
                    $isManualBackend = $oldBackend !== null && $oldBackend !== '' && ! in_array($oldBackend, $moduleNames, true);
                @endphp
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label for="backend" class="label">{{ __('bank_accounts.create.backend') }}</label>
                        @if (!empty($modules) && ! $isManualBackend)
                            <button type="button" id="backend-manual-toggle" class="link text-sm">{{ __('bank_accounts.create.enter_manually') }}</button>
                        @endif
                    </div>
                    <div id="backend-field">
                        @if (!empty($modules) && ! $isManualBackend)
                            <select name="backend" id="backend" required class="input">
                                <option value="" disabled @selected($oldBackend === null || $oldBackend === '')>{{ __('bank_accounts.create.select_module') }}</option>
                                @foreach ($modules as $module)
                                    <option value="{{ $module['name'] }}" @selected($oldBackend === $module['name'])>{{ $module['name'] }}@if ($module['description']) — {{ $module['description'] }}@endif</option>
                                @endforeach
                            </select>
                        @else
                            <input type="text" name="backend" id="backend" value="{{ $oldBackend }}" placeholder="{{ __('bank_accounts.create.backend_placeholder') }}" required class="input">
                        @endif
                    </div>
                    <p class="help">
                        @if (!empty($modules))
                            {{ __('bank_accounts.create.modules_help') }}
                        @else
                            {{ __('bank_accounts.create.modules_missing_help') }}
                        @endif
                    </p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="login" class="label">{{ __('bank_accounts.create.login') }}</label>
                        <input type="text" name="login" id="login" value="{{ old('login') }}" autocomplete="off" class="input">
                    </div>
                    <div>
                        <label for="password" class="label">{{ __('bank_accounts.create.password') }}</label>
                        <input type="password" name="password" id="password" autocomplete="new-password" class="input">
                    </div>
                </div>
                @php($selectedBackend = $oldBackend)
                <div id="module-options">
                    @foreach ($moduleOptions as $module => $options)
                        <div data-module-options-for="{{ $module }}" class="{{ $selectedBackend === $module ? 'grid gap-4 sm:grid-cols-2' : 'hidden' }}">
                            @foreach ($options as $key => $option)
                                <div>
                                    <label for="module-option-{{ $module }}-{{ $key }}" class="label">{{ __($option['label']) }}</label>
                                    @if (isset($option['choices']))
                                        <select name="module_options[{{ $key }}]" id="module-option-{{ $module }}-{{ $key }}" class="input" data-module-option data-option-key="{{ $key }}" data-required="{{ ! empty($option['required']) ? '1' : '0' }}" @disabled($selectedBackend !== $module)>
                                            <option value="">{{ __('bank_accounts.create.select_option') }}</option>
                                            @foreach ($option['choices'] as $value => $label)
                                                <option value="{{ $value }}" @selected(old('module_options.'.$key, $option['default'] ?? '') === $value)>{{ $label }} ({{ $value }})</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <input type="text" name="module_options[{{ $key }}]" id="module-option-{{ $module }}-{{ $key }}" value="{{ old('module_options.'.$key, $option['default'] ?? '') }}" class="input" data-module-option data-option-key="{{ $key }}" data-required="{{ ! empty($option['required']) ? '1' : '0' }}" @disabled($selectedBackend !== $module)>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
                <p class="help">{{ __('bank_accounts.create.credentials_help') }}</p>
                <div>
                    <label for="sync_since" class="label">{{ __('bank_accounts.create.sync_since') }}</label>
                    <input type="date" name="sync_since" id="sync_since" value="{{ old('sync_since') }}" class="input">
                    <p class="help">{{ __('bank_accounts.create.sync_since_help') }}</p>
                </div>
                <details id="advanced-options">
                    <summary class="link disclosure-summary text-sm">{{ __('bank_accounts.create.advanced') }}</summary>
                    <div class="mt-2">
                        <label for="extra_options" class="label">{{ __('bank_accounts.create.extra_options') }}</label>
                        <textarea name="extra_options" id="extra_options" rows="3" placeholder="{{ __('bank_accounts.create.extra_options_placeholder') }}" class="input">{{ old('extra_options') }}</textarea>
                        <p class="help">{{ __('bank_accounts.create.extra_options_help_before') }} <code>website=...</code>{{ __('bank_accounts.create.extra_options_help_after') }}</p>
                    </div>
                </details>
            </section>

            <section aria-labelledby="account-selection-title" class="border-t border-line pt-6">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 id="account-selection-title" class="text-lg font-semibold">{{ __('bank_accounts.create.accounts_title') }}</h2>
                        <p class="help">{{ __('bank_accounts.create.accounts_help') }}</p>
                    </div>
                    <button type="button" id="check-connection" data-url="{{ route('bank-accounts.accounts') }}" data-csrf="{{ csrf_token() }}" class="btn-secondary">{{ __('bank_accounts.create.check_connection') }}</button>
                </div>
                <div id="accounts-area" data-manual-label="{{ old('account_id') }}" class="mt-4">
                    <p class="text-sm text-muted">{{ __('bank_accounts.create.accounts_before') }} <strong>{{ __('bank_accounts.create.accounts_strong') }}</strong> {{ __('bank_accounts.create.accounts_middle') }} <button type="button" id="account-id-manual" class="link">{{ __('bank_accounts.create.accounts_manual') }}</button>{{ __('bank_accounts.create.accounts_suffix') }}</p>
                </div>
                <p class="help" id="check-connection-hint" role="status" aria-live="polite"></p>
            </section>

            <div class="border-t border-line pt-5">
                <p class="help">{{ __('bank_accounts.create.imported_before') }} <strong>{{ __('bank_accounts.create.imported_strong') }}</strong>{{ __('bank_accounts.create.imported_after') }}</p>
                <div class="mt-5 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <a href="{{ route('profile') }}" class="btn-secondary">{{ __('common.actions.cancel') }}</a>
                    <button type="submit" class="btn-primary">{{ __('bank_accounts.create.submit') }}</button>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('head')
    <link rel="stylesheet" href="{{ asset('css/ui.css') }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/bank-accounts.js') }}" defer></script>
@endpush
