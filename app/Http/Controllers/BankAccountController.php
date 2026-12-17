<?php

namespace App\Http\Controllers;

use App\Jobs\SyncBankAccount;
use App\Models\BankAccount;
use App\Services\WoobClient;
use App\Services\WoobException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class BankAccountController extends Controller
{
    /**
     * JSON progress feed for the profile page polling: one entry per owned account.
     */
    public function statuses()
    {
        $accounts = BankAccount::where('user_id', Auth::id())
            ->orderBy('id')
            ->get();

        return response()->json([
            'accounts' => $accounts->map(function (BankAccount $account) {
                return [
                    'id' => $account->id,
                    'status' => $account->sync_status,
                    'result' => $account->sync_result,
                    'synced_at' => $account->last_synced_at?->format('M j, Y H:i'),
                ];
            }),
        ]);
    }

    /**
     * Show the form to add a bank account (entirely UI-driven, no woob CLI needed).
     * The backend dropdown is fed by the woob modules installed on the host;
     * when they cannot be listed (woob missing), the form falls back to a text input.
     */
    public function create()
    {
        try {
            $modules = app(WoobClient::class)->listModules();
        } catch (WoobException) {
            $modules = [];
        }

        return view('bank-accounts.create', compact('modules'));
    }

    /**
     * Store a new bank account. Credentials are saved encrypted (encrypted:array cast).
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            // JSON [{id, label}, ...] maintained by the account picker: several
            // accounts can be added at once; the woob label becomes the name.
            'account_selection' => ['required', 'string', 'max:65535'],
            'backend' => ['required', 'string', 'regex:/^[A-Za-z0-9_]+$/'],
            'login' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'extra_options' => ['nullable', 'string', 'max:2000'],
            // Only import woob operations from this date on (empty = whole history).
            'sync_since' => ['nullable', 'date_format:Y-m-d'],
        ]);

        // Decode and validate the selection into account_id => name pairs.
        $selection = json_decode((string) $data['account_selection'], true);
        $accounts = [];
        if (is_array($selection)) {
            foreach ($selection as $entry) {
                if (! is_array($entry) || ! isset($entry['id']) || ! is_string($entry['id']) || $entry['id'] === '') {
                    continue;
                }
                $id = $entry['id'];
                if (str_starts_with($id, '-') || ! preg_match('/^[A-Za-z0-9_.@-]+$/', $id)) {
                    return redirect()->back()
                        ->withErrors(['account_selection' => "Invalid account id: {$id}"])
                        ->withInput();
                }
                $label = isset($entry['label']) && is_string($entry['label']) ? trim($entry['label']) : '';
                $accounts[$id] = $label !== '' ? $label : $id;
            }
        }
        if ($accounts === []) {
            return redirect()->back()
                ->withErrors(['account_selection' => 'Select at least one account.'])
                ->withInput();
        }

        $credentials = $this->buildCredentials($data);

        // Create one bank account per selected woob account (skipping duplicates).
        $created = 0;
        $skipped = 0;
        foreach ($accounts as $accountId => $name) {
            $exists = BankAccount::where('user_id', Auth::id())
                ->where('backend', $data['backend'])
                ->where('account_id', $accountId)
                ->exists();
            if ($exists) {
                $skipped++;

                continue;
            }

            BankAccount::create([
                'user_id' => Auth::id(),
                'name' => mb_substr($name, 0, 255),
                'backend' => $data['backend'],
                'account_id' => $accountId,
                // Null when no credentials given: sync then uses the host's woob config.
                'credentials' => $credentials,
                'sync_since' => $data['sync_since'] ?? null,
            ]);
            $created++;
        }

        if ($created === 0) {
            return redirect()->back()
                ->withErrors(['account_selection' => 'These bank accounts are already registered.'])
                ->withInput();
        }

        $status = "Added {$created} bank account".($created > 1 ? 's' : '').'.';
        if ($skipped > 0) {
            $status .= " {$skipped} already registered.";
        }

        return redirect()->route('profile')->with('status', $status);
    }

    /**
     * Show the form to rename a bank account.
     */
    public function edit($id)
    {
        $account = BankAccount::where('user_id', Auth::id())->findOrFail($id);

        return view('bank-accounts.edit', compact('account'));
    }

    /**
     * Rename a bank account (the name initially comes from the woob account label).
     */
    public function update(Request $request, $id)
    {
        $account = BankAccount::where('user_id', Auth::id())->findOrFail($id);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $account->update(['name' => $data['name']]);

        return redirect()->route('profile')
            ->with('status', 'Bank account renamed.');
    }

    /**
     * Delete a bank account (its synced transactions are kept, just unlinked).
     */
    public function destroy($id)
    {
        $account = BankAccount::where('user_id', Auth::id())->findOrFail($id);
        $account->delete();

        return redirect()->route('profile')
            ->with('status', 'Bank account removed.');
    }

    /**
     * Queue a sync of one bank account; the job updates sync_status/sync_result
     * and the profile page polls the progress live.
     */
    public function sync($id)
    {
        $account = BankAccount::where('user_id', Auth::id())->findOrFail($id);

        // Server-side guard: the button is disabled client-side only while the
        // page polls, so a double click or two tabs could queue two jobs for
        // the same account (duplicate woob calls, and a firstOrCreate race on
        // the unique index would fail the job although the import succeeded).
        // The claim is atomic (conditional update) so overlapping requests
        // cannot both pass a read-then-write check. sync_status is nullable
        // and NULL for never-synced accounts, which must count as claimable.
        $claimed = BankAccount::where('id', $account->id)
            ->where(fn ($q) => $q
                ->whereNotIn('sync_status', ['queued', 'running'])
                ->orWhereNull('sync_status'))
            ->update(['sync_status' => 'queued', 'sync_result' => null]);

        if ($claimed === 0) {
            return redirect()->route('profile')
                ->with('status', "A sync is already in progress for this bank account ({$account->name}).");
        }

        SyncBankAccount::dispatch($account->id);

        return redirect()->route('profile')
            ->with('status', "Sync queued for “{$account->name}”.");
    }

    /**
     * Helper for the create form: list the accounts of a woob module without
     * saving anything (credentials are used only for this one call).
     */
    public function accounts(Request $request)
    {
        $data = $request->validate([
            'backend' => ['required', 'string', 'regex:/^[A-Za-z0-9_]+$/'],
            'login' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'extra_options' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $accounts = app(WoobClient::class)->listAccounts($data['backend'], $this->buildCredentials($data));
        } catch (WoobException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['accounts' => $accounts]);
    }

    /**
     * Build the woob credential options array; null when nothing was provided
     * (host woob config fallback).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>|null
     */
    private function buildCredentials(array $data): ?array
    {
        $credentials = [];
        if (! empty($data['login'])) {
            $credentials['login'] = $data['login'];
        }
        if (! empty($data['password'])) {
            $credentials['password'] = $data['password'];
        }
        foreach ($this->parseExtraOptions($data['extra_options'] ?? null) as $key => $value) {
            $credentials[$key] = $value;
        }

        return $credentials === [] ? null : $credentials;
    }

    /**
     * Parse "key=value" lines of module-specific extra options.
     *
     * @return array<string, string>
     */
    private function parseExtraOptions(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $options = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $pos = strpos($line, '=');
            if ($pos === false) {
                throw ValidationException::withMessages(['extra_options' => "Invalid line (expected key=value): {$line}"]);
            }
            $key = trim(substr($line, 0, $pos));
            if (! preg_match('/^[A-Za-z0-9_]+$/', $key)) {
                throw ValidationException::withMessages(['extra_options' => "Invalid option name: {$key}"]);
            }
            $options[$key] = trim(substr($line, $pos + 1));
        }

        return $options;
    }
}
