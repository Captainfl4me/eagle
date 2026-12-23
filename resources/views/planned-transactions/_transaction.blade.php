@php
    $isPending = $transaction->status === \App\Models\Transaction::STATUS_PENDING;
    $isOverdue = $isPending && $transaction->planned_date->isBefore(now()->startOfDay());
    $typeLabel = ucfirst($transaction->transaction_type);
    $amount = $transaction->signedAmount();
    $actualDate = $transaction->actual_date ?? $transaction->date;
    $editOpen = $errors->hasBag('updatePlannedTransaction') && old('transaction_id') == $transaction->id;
    $completeOpen = $errors->hasBag('completePlannedTransaction') && old('transaction_id') == $transaction->id;
    $matchError = $errors->hasBag('matchPlannedTransaction') && old('transaction_id') == $transaction->id;
    $matchingTransactions = $matchingTransactions ?? collect();
    $matchedActual = $transaction->matchedTransaction;
@endphp

<li class="card" data-transaction-id="{{ $transaction->id }}">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="badge {{ $transaction->transaction_type === \App\Models\Transaction::TYPE_DEBIT ? 'border-danger/40 text-danger' : 'border-success/40 text-success' }}">{{ $typeLabel }}</span>
                <span class="badge {{ $isPending ? 'border-primary/40 text-primary' : 'border-success/40 text-success' }}">{{ $isPending ? 'Pending' : 'Confirmed' }}</span>
                @if ($isOverdue)
                    <span class="badge border-danger/40 text-danger">Overdue</span>
                @endif
            </div>
            <h4 class="mt-3 break-words font-semibold">{{ $transaction->description ?: $typeLabel.' movement' }}</h4>
            <p class="mt-1 text-sm text-muted">{{ $transaction->budget?->name ?? 'Uncategorized' }}</p>
            <dl class="mt-3 space-y-1 text-sm">
                <div class="flex flex-wrap gap-x-2">
                    <dt class="text-muted">Planned date:</dt>
                    <dd><time datetime="{{ $transaction->planned_date->format('Y-m-d') }}">{{ $transaction->planned_date->format('M j, Y') }}</time></dd>
                </div>
                @if (! $isPending)
                    <div class="flex flex-wrap gap-x-2">
                        <dt class="text-muted">Actual date:</dt>
                        <dd><time datetime="{{ $actualDate->format('Y-m-d') }}">{{ $actualDate->format('M j, Y') }}</time></dd>
                    </div>
                @endif
            </dl>
            @if ($isOverdue)
                <p class="mt-2 font-medium text-danger">The planned date has passed. Choose a suggested match below or confirm the movement manually.</p>
            @endif
        </div>
        <p class="shrink-0 text-xl {{ $amount < 0 ? 'amount-negative' : ($amount > 0 ? 'amount-positive' : '') }}">
            <span class="sr-only">Signed amount: </span>{{ \App\Support\Money::format($amount, true) }}
        </p>
    </div>

    @if ($isPending && $matchError)
        <p class="mt-4 rounded-lg border border-danger/30 bg-danger/5 p-3 text-sm text-danger" role="alert">{{ $errors->getBag('matchPlannedTransaction')->first('matched_transaction_id') }}</p>
    @endif

    @if (! $isPending && $matchedActual)
        <div class="mt-4 rounded-lg border border-success/30 bg-success/5 p-3 text-sm">
            <p class="font-medium text-success">Matched actual transaction</p>
            <a href="{{ route('transactions.index', ['month' => $matchedActual->date->format('Y-m')]).'#transaction-'.$matchedActual->id }}" class="link mt-1 inline-block break-words font-medium">
                {{ $matchedActual->description ?: 'Actual transaction #'.$matchedActual->id }} · {{ $matchedActual->date->format('M j, Y') }}
            </a>
            <p class="help">The linked actual transaction is included in monthly activity and realized totals once.</p>
        </div>
    @endif

    @if ($isOverdue)
        <section class="mt-4 rounded-lg border border-primary/30 bg-primary/5 p-3" aria-labelledby="matches-{{ $transaction->id }}-title">
            <h5 id="matches-{{ $transaction->id }}-title" class="font-semibold">Suggested matches</h5>
            <p class="help">Actual transactions with the same amount, category and direction, dated on or after the planned date. Both manual and bank-synced transactions are included.</p>
            @if ($matchingTransactions->isNotEmpty())
                <ul class="mt-3 space-y-2">
                    @foreach ($matchingTransactions as $match)
                        <li>
                            <form method="POST" action="{{ route('planned-transactions.match', $transaction->id) }}">
                                @csrf
                                <input type="hidden" name="transaction_id" value="{{ $transaction->id }}">
                                <input type="hidden" name="matched_transaction_id" value="{{ $match->id }}">
                                @include('planned-transactions._filter-inputs')
                                <button type="submit" class="flex w-full flex-col gap-1 rounded-lg border border-line bg-surface-alt p-3 text-left hover:border-primary" aria-label="Close with transaction: {{ $match->description ?: 'transaction #'.$match->id }}, {{ $match->date->format('Y-m-d') }}">
                                    <span class="break-words font-medium">{{ $match->description ?: 'Actual transaction #'.$match->id }}</span>
                                    <span class="text-sm text-muted">{{ $match->date->format('M j, Y') }} · {{ $match->budget?->name ?? 'Uncategorized' }} · {{ $match->bank_account_id ? 'Synced' : 'Manual' }} · {{ \App\Support\Money::format($match->is_credit ? (float) $match->amount : -(float) $match->amount, true) }}</span>
                                    <span class="text-sm font-medium text-primary">Close the planned transaction with this actual transaction</span>
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="mt-3 text-sm text-muted">No available actual transaction matches these criteria yet.</p>
            @endif
        </section>
    @endif

    <div class="mt-4 border-t border-line pt-4">
        <div class="flex flex-wrap items-start gap-2">
            @if ($isPending)
                <details class="min-w-0" @if ($completeOpen) open @endif>
                    <summary class="btn-primary disclosure-summary">Confirm movement</summary>
                    <form method="POST" action="{{ route('planned-transactions.complete', $transaction->id) }}" class="mt-3 grid min-w-0 gap-3 rounded-lg bg-surface-alt p-3 sm:min-w-80">
                        @csrf
                        <input type="hidden" name="transaction_id" value="{{ $transaction->id }}">
                        @include('planned-transactions._filter-inputs')
                        <div>
                            <label for="actual-date-{{ $transaction->id }}" class="label">Actual date</label>
                            <input type="date" name="actual_date" id="actual-date-{{ $transaction->id }}" value="{{ $completeOpen ? old('actual_date', now()->toDateString()) : now()->toDateString() }}" required class="input" @if ($completeOpen && $errors->getBag('completePlannedTransaction')->has('actual_date')) aria-invalid="true" aria-describedby="actual-date-{{ $transaction->id }}-error" @endif>
                            @if ($completeOpen)
                                @include('partials.field-error', ['field' => 'actual_date', 'bag' => 'completePlannedTransaction', 'id' => 'actual-date-'.$transaction->id.'-error'])
                            @endif
                        </div>
                        <p class="help">Defaults to today. Use the date the money actually moved; this controls the monthly activity and realized totals.</p>
                        <button type="submit" class="btn-primary">Confirm and include in totals</button>
                    </form>
                </details>
            @else
                <form method="POST" action="{{ route('planned-transactions.reopen', $transaction->id) }}" data-confirm="{{ $matchedActual ? 'Move this movement back to pending? The matched actual transaction will remain in your activity.' : 'Move this movement back to pending? It will be removed from realized totals.' }}">
                    @csrf
                    @include('planned-transactions._filter-inputs')
                    <button type="submit" class="btn-secondary">Move back to pending</button>
                </form>
            @endif

            <details class="min-w-0" @if ($editOpen) open @endif>
                <summary class="btn-secondary disclosure-summary">Edit</summary>
                <div class="mt-4 min-w-0 border-t border-line pt-4 sm:min-w-80">
                    @include('planned-transactions._form', ['transaction' => $transaction])
                </div>
            </details>

            <form method="POST" action="{{ route('planned-transactions.destroy', $transaction->id) }}" data-confirm="{{ $matchedActual ? 'Delete this planned movement? The matched actual transaction will be kept.' : ($isPending ? 'Delete this planned movement? This cannot be undone.' : 'Delete this confirmed movement and remove it from realized totals? This cannot be undone.') }}">
                @csrf
                @method('DELETE')
                @include('planned-transactions._filter-inputs')
                <button type="submit" class="btn-ghost text-danger">Delete</button>
            </form>
        </div>
    </div>
</li>
