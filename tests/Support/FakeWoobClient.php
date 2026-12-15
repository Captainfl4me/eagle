<?php

namespace Tests\Support;

use App\Services\WoobClient;
use App\Services\WoobException;

/**
 * In-memory woob client for tests: no process, no temp dirs, no network.
 */
class FakeWoobClient extends WoobClient
{
    /** @var array<int, array<string, mixed>> */
    public array $historyOps = [];

    /** @var array<int, array<string, mixed>> */
    public array $accounts = [];

    public ?WoobException $exception = null;

    /** @var array<int, array<string, mixed>> */
    public array $historyCalls = [];

    public function __construct(array $historyOps = [], array $accounts = [])
    {
        // Intentionally skip the parent constructor: no binary/config needed.
        $this->historyOps = $historyOps;
        $this->accounts = $accounts;
    }

    public function listAccounts(string $module, ?array $credentials): array
    {
        if ($this->exception) {
            throw $this->exception;
        }

        return $this->accounts;
    }

    public function history(string $accountId, string $module, ?array $credentials, string $instance): array
    {
        $this->historyCalls[] = [
            'account_id' => $accountId,
            'module' => $module,
            'credentials' => $credentials,
            'instance' => $instance,
        ];
        if ($this->exception) {
            throw $this->exception;
        }

        return $this->historyOps;
    }
}
