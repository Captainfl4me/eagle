@extends('layouts.app')

@section('title', __('bank_accounts.edit.title'))

@section('content')
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('profile') }}" class="link text-sm">{{ __('bank_accounts.edit.back') }}</a>
        <div class="page-header mt-4">
            <div>
                <h1 class="page-title">{{ __('bank_accounts.edit.heading') }}</h1>
                <p class="help">{{ __('bank_accounts.edit.subtitle', ['name' => $account->name, 'backend' => $account->backend, 'id' => $account->account_id]) }}</p>
            </div>
        </div>

        <form method="POST" action="{{ route('bank-accounts.update', $account->id) }}" id="bank-account-form" class="card space-y-5">
            @csrf
            @method('PATCH')
            <div>
                <label for="name" class="label">{{ __('bank_accounts.edit.label') }}</label>
                <input type="text" name="name" id="name" value="{{ old('name', $account->name) }}" placeholder="{{ __('bank_accounts.edit.label_placeholder') }}" required maxlength="255" class="input" @if ($errors->has('name')) aria-describedby="name-error" @endif aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}">
                @include('partials.field-error', ['field' => 'name'])
            </div>
            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <a href="{{ route('profile') }}" class="btn-secondary">{{ __('common.actions.cancel') }}</a>
                <button type="submit" class="btn-primary">{{ __('common.actions.save') }}</button>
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
