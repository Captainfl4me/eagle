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
                    'synced_at' => $account->last_synced_at?->translatedFormat(__('common.date_time_format')),
                    'claim_stale' => $account->syncClaimIsStale(),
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

        $moduleOptions = config('woob_modules', []);

        return view('bank-accounts.create', compact('modules', 'moduleOptions'));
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
            'module_options' => ['sometimes', 'array'],
            'module_options.*' => ['nullable', 'string', 'max:255'],
            'extra_options' => ['nullable', 'string', 'max:2000'],
            // Only import woob operations from this date on (empty = whole history).
            'sync_since' => ['nullable', 'date_format:Y-m-d'],
        ], [], $this->moduleValidationAttributes());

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
                        ->withErrors(['account_selection' => __('messages.invalid_account_id', ['id' => $id])])
                        ->withInput();
                }
                $label = isset($entry['label']) && is_string($entry['label']) ? trim($entry['label']) : '';
                $accounts[$id] = $label !== '' ? $label : $id;
            }
        }
        if ($accounts === []) {
            return redirect()->back()
                ->withErrors(['account_selection' => __('messages.select_one_account')])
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
                ->withErrors(['account_selection' => __('messages.accounts_already_registered')])
                ->withInput();
        }

        $status = trans_choice('messages.bank_account_added', $created, ['count' => $created]);
        if ($skipped > 0) {
            $status .= ' '.trans_choice('messages.bank_account_skipped', $skipped, ['count' => $skipped]);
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
            ->with('status', __('messages.bank_account_renamed'));
    }

    /**
     * Delete a bank account (its synced transactions are kept, just unlinked).
     */
    public function destroy($id)
    {
        $account = BankAccount::where('user_id', Auth::id())->findOrFail($id);
        $account->delete();

        return redirect()->route('profile')
            ->with('status', __('messages.bank_account_removed'));
    }

    /**
     * Queue a sync of one bank account; the job updates sync_status/sync_result
     * and the profile page polls the progress live.
     */
    public function sync($id)
    {
        $account = BankAccount::where('user_id', Auth::id())->findOrFail($id);

        // Share the same atomic claim with bank:sync so a double click, two
        // tabs, or a CLI/cron run cannot overlap another attempt on this account.
        if (! BankAccount::claimSync($account->id)) {
            return redirect()->route('profile')
                ->with('status', __('messages.sync_already_in_progress', ['name' => $account->name]));
        }

        SyncBankAccount::dispatch($account->id);

        return redirect()->route('profile')
            ->with('status', __('messages.sync_queued', ['name' => $account->name]));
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
            'module_options' => ['sometimes', 'array'],
            'module_options.*' => ['nullable', 'string', 'max:255'],
            'extra_options' => ['nullable', 'string', 'max:2000'],
        ], [], $this->moduleValidationAttributes());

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
        $moduleOptions = $this->parseModuleOptions($data);
        $extraOptions = $this->parseExtraOptions($data['extra_options'] ?? null);
        $hasLogin = $this->hasCredentialValue($data['login'] ?? null);
        $hasPassword = $this->hasCredentialValue($data['password'] ?? null);

        if ($moduleOptions !== [] && ! $hasLogin && ! $hasPassword && $extraOptions === []) {
            throw ValidationException::withMessages([
                'module_options' => __('bank_accounts.create.options_require_credentials'),
            ]);
        }

        $credentials = [];
        if ($hasLogin) {
            $credentials['login'] = $data['login'];
        }
        if ($hasPassword) {
            $credentials['password'] = $data['password'];
        }
        foreach ($moduleOptions as $key => $value) {
            $credentials[$key] = $value;
        }
        foreach ($extraOptions as $key => $value) {
            $credentials[$key] = $value;
        }
        $this->validateRequiredModuleOptions($data, $credentials);

        return $credentials === [] ? null : $credentials;
    }

    private function hasCredentialValue(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }

    private function moduleValidationAttributes(): array
    {
        $attributes = ['module_options' => __('bank_accounts.create.module_options')];

        foreach (config('woob_modules', []) as $options) {
            foreach ($options as $key => $definition) {
                $attributes['module_options.'.$key] = __($definition['label']);
            }
        }

        return $attributes;
    }

    private function validateRequiredModuleOptions(array $data, array $credentials): void
    {
        if ($credentials === []) {
            return;
        }

        $definitions = config('woob_modules.'.($data['backend'] ?? ''), []);
        foreach ($definitions as $key => $definition) {
            if (! empty($definition['required']) && (! isset($credentials[$key]) || $credentials[$key] === '')) {
                throw ValidationException::withMessages([
                    'module_options.'.$key => __('validation.required', ['attribute' => __($definition['label'])]),
                ]);
            }
        }
    }

    private function parseModuleOptions(array $data): array
    {
        $definitions = config('woob_modules.'.($data['backend'] ?? ''), []);
        $options = [];
        foreach ($data['module_options'] ?? [] as $key => $value) {
            if (! is_string($key) || ! array_key_exists($key, $definitions)) {
                throw ValidationException::withMessages(['module_options' => __('messages.invalid_option_name', ['key' => $key])]);
            }
            if ($value !== null && $value !== '') {
                if (isset($definitions[$key]['choices']) && ! array_key_exists($value, $definitions[$key]['choices'])) {
                    throw ValidationException::withMessages([
                        'module_options.'.$key => __('validation.in', ['attribute' => __($definitions[$key]['label'])]),
                    ]);
                }
                $options[$key] = $value;
            }
        }

        return $options;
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
                throw ValidationException::withMessages(['extra_options' => __('messages.invalid_option_line', ['line' => $line])]);
            }
            $key = trim(substr($line, 0, $pos));
            if (! preg_match('/^[A-Za-z0-9_]+$/', $key)) {
                throw ValidationException::withMessages(['extra_options' => __('messages.invalid_option_name', ['key' => $key])]);
            }
            $options[$key] = trim(substr($line, $pos + 1));
        }

        return $options;
    }
}
