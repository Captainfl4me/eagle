<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\Budget;
use App\Services\BankSyncService;
use App\Services\WoobClient;
use App\Services\WoobException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class BankAccountController extends Controller
{
    /**
     * List the authenticated user's bank accounts.
     */
    public function index()
    {
        $accounts = BankAccount::where('user_id', Auth::id())
            ->with('defaultBudget')
            ->orderBy('name')
            ->get();

        return view('bank-accounts.index', compact('accounts'));
    }

    /**
     * Show the form to add a bank account (entirely UI-driven, no woob CLI needed).
     */
    public function create()
    {
        $budgets = Budget::where('user_id', Auth::id())->orderBy('name')->get();

        return view('bank-accounts.create', compact('budgets'));
    }

    /**
     * Store a new bank account. Credentials are saved encrypted (encrypted:array cast).
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'backend' => ['required', 'string', 'regex:/^[A-Za-z0-9_]+$/'],
            'account_id' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_.@-]+$/', 'not_regex:/^-/'],
            'default_budget_id' => ['required', 'integer'],
            'login' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'extra_options' => ['nullable', 'string', 'max:2000'],
        ]);

        $budget = Budget::where('user_id', Auth::id())->find($data['default_budget_id']);
        if (! $budget) {
            return redirect()->back()
                ->withErrors(['default_budget_id' => 'The selected budget is invalid.'])
                ->withInput();
        }

        $exists = BankAccount::where('user_id', Auth::id())
            ->where('backend', $data['backend'])
            ->where('account_id', $data['account_id'])
            ->exists();
        if ($exists) {
            return redirect()->back()
                ->withErrors(['account_id' => 'This bank account is already registered.'])
                ->withInput();
        }

        $credentials = $this->buildCredentials($data);

        BankAccount::create([
            'user_id' => Auth::id(),
            'name' => $data['name'],
            'backend' => $data['backend'],
            'account_id' => $data['account_id'],
            'default_budget_id' => $budget->id,
            // Null when no credentials given: sync then uses the host's woob config.
            'credentials' => $credentials,
        ]);

        return redirect()->route('bank-accounts.index')
            ->with('status', 'Bank account added.');
    }

    /**
     * Delete a bank account (its synced transactions are kept, just unlinked).
     */
    public function destroy($id)
    {
        $account = BankAccount::where('user_id', Auth::id())->findOrFail($id);
        $account->delete();

        return redirect()->route('bank-accounts.index')
            ->with('status', 'Bank account removed.');
    }

    /**
     * Sync one bank account now (UI button).
     */
    public function sync($id)
    {
        $account = BankAccount::where('user_id', Auth::id())->findOrFail($id);

        try {
            $result = app(BankSyncService::class)->syncAccount($account);
        } catch (WoobException $e) {
            return redirect()->route('bank-accounts.index')
                ->withErrors(['sync' => $e->getMessage()]);
        }

        return redirect()->route('bank-accounts.index')
            ->with('status', "Sync complete: {$result['imported']} imported, {$result['skipped']} already known (of {$result['total']}).");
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
