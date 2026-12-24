@extends('layouts.app')

@section('title', __('budgets.create.title'))

@section('content')
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('budgets.index') }}" class="link text-sm">{{ __('budgets.create.back') }}</a>
        <div class="page-header mt-4">
            <div>
                <h1 class="page-title">{{ __('budgets.create.heading') }}</h1>
                <p class="help">{{ __('budgets.create.subtitle') }}</p>
            </div>
        </div>

        <form method="POST" action="{{ route('budgets.store') }}" class="card space-y-5">
            @csrf
            <div>
                <label for="name" class="label">{{ __('budgets.create.name') }}</label>
                <input type="text" name="name" id="name" value="{{ old('name') }}" placeholder="{{ __('budgets.create.name_placeholder') }}" required autofocus maxlength="255" class="input" @if ($errors->has('name')) aria-describedby="name-error" @endif aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}">
                @include('partials.field-error', ['field' => 'name'])
            </div>
            <div>
                <label for="start_month" class="label">{{ __('budgets.create.start_month') }}</label>
                <input type="month" name="start_month" id="start_month" value="{{ old('start_month') }}" required class="input" @if ($errors->has('start_month')) aria-describedby="start_month-error" @endif aria-invalid="{{ $errors->has('start_month') ? 'true' : 'false' }}">
                @include('partials.field-error', ['field' => 'start_month'])
            </div>
            <div>
                <label for="start_amount" class="label">{{ __('budgets.create.start_amount', ['currency' => config('app.currency')]) }}</label>
                <input type="number" name="start_amount" id="start_amount" step="0.01" min="0" inputmode="decimal" placeholder="{{ __('budgets.create.amount_placeholder') }}" value="{{ old('start_amount') }}" required class="input" @if ($errors->has('start_amount')) aria-describedby="start_amount-error" @endif aria-invalid="{{ $errors->has('start_amount') ? 'true' : 'false' }}">
                @include('partials.field-error', ['field' => 'start_amount'])
            </div>
            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <a href="{{ route('budgets.index') }}" class="btn-secondary">{{ __('common.actions.cancel') }}</a>
                <button type="submit" class="btn-primary">{{ __('budgets.create.submit') }}</button>
            </div>
        </form>
    </div>
@endsection
