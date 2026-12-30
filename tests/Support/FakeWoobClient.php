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

    /** @var array<int, array{name: string, description: string}> */
    public array $modules = [];

    public array $accountCalls = [];

    public ?WoobException $exception = null;

    public ?int $exceptionAfter = null;

    public ?\Closure $afterOperation = null;

    /** @var array<int, array<string, mixed>> */
    public array $historyCalls = [];

    /** @var array<int, array<string, mixed>> */
    public array $streamCalls = [];

    public int $streamedOperations = 0;

    public function __construct(array $historyOps = [], array $accounts = [], array $modules = [])
    {
        // Intentionally skip the parent constructor: no binary/config needed.
        $this->historyOps = $historyOps;
        $this->accounts = $accounts;
        $this->modules = $modules;
    }

    public function listModules(): array
    {
        if ($this->exception) {
            throw $this->exception;
        }

        return $this->modules;
    }

    public function listAccounts(string $module, ?array $credentials): array
    {
        $this->accountCalls[] = ['module' => $module, 'credentials' => $credentials];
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

    public function streamHistory(string $accountId, string $module, ?array $credentials, string $instance, callable $consumer, ?int $operationLimit = null): array
    {
        $call = [
            'account_id' => $accountId,
            'module' => $module,
            'credentials' => $credentials,
            'instance' => $instance,
            'limit' => $operationLimit,
        ];
        $this->streamCalls[] = $call;

        if ($this->exception && $this->exceptionAfter === null) {
            throw $this->exception;
        }

        $this->streamedOperations = 0;
        $stoppedEarly = false;
        $ops = $operationLimit !== null && $operationLimit > 0
            ? array_slice($this->historyOps, 0, $operationLimit)
            : $this->historyOps;

        foreach ($ops as $op) {
            if ($this->exception && $this->exceptionAfter === $this->streamedOperations) {
                throw $this->exception;
            }

            $this->streamedOperations++;
            $continue = $consumer($op);
            if ($this->afterOperation !== null) {
                ($this->afterOperation)($op, $this->streamedOperations);
            }

            if ($continue === false) {
                $stoppedEarly = true;
                break;
            }
        }

        if (! $stoppedEarly && $this->exception && $this->exceptionAfter === $this->streamedOperations) {
            throw $this->exception;
        }

        return ['seen' => $this->streamedOperations, 'stoppedEarly' => $stoppedEarly];
    }
}
