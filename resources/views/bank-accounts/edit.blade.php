@extends('layouts.app')

@section('title', 'Rename bank account')

@section('content')
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('profile') }}" class="link text-sm">← Profile</a>
        <div class="page-header mt-4">
            <div>
                <h1 class="page-title">Rename Bank Account</h1>
                <p class="help">“{{ $account->name }}” (woob: {{ $account->backend }} · account {{ $account->account_id }})</p>
            </div>
        </div>

        <form method="POST" action="{{ route('bank-accounts.update', $account->id) }}" id="bank-account-form" class="card space-y-5">
            @csrf
            @method('PATCH')
            <div>
                <label for="name" class="label">Label</label>
                <input type="text" name="name" id="name" value="{{ old('name', $account->name) }}" placeholder="e.g., Everyday checking" required maxlength="255" class="input" @if ($errors->has('name')) aria-describedby="name-error" @endif aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}">
                @include('partials.field-error', ['field' => 'name'])
            </div>
            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <a href="{{ route('profile') }}" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-primary">Save</button>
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
