<?php

namespace Tests\Unit;

use App\Jobs\SyncBankAccount;
use App\Support\BankSyncTimeouts;
use Tests\TestCase;

class SyncTimeoutTest extends TestCase
{
    public function test_timeout_calculation_enforces_safe_minimums(): void
    {
        $this->assertSame(
            ['woob' => 480, 'job' => 540, 'retry' => 600, 'claim' => 660],
            BankSyncTimeouts::calculate(480),
        );
        $this->assertSame(
            ['woob' => 480, 'job' => 540, 'retry' => 600, 'claim' => 660],
            BankSyncTimeouts::calculate(480, 360, 420),
        );
        $this->assertSame(
            ['woob' => 900, 'job' => 960, 'retry' => 1020, 'claim' => 1080],
            BankSyncTimeouts::calculate(900, 360, 420),
        );
        $this->assertSame(
            ['woob' => 480, 'job' => 540, 'retry' => 1200, 'claim' => 1260],
            BankSyncTimeouts::calculate(480, 1200, 660),
        );
    }

    public function test_environment_configuration_uses_calculated_timeouts(): void
    {
        $timeouts = BankSyncTimeouts::fromEnvironment();

        $this->assertSame($timeouts['woob'], (int) config('services.woob.timeout'));
        $this->assertSame($timeouts['job'], (new SyncBankAccount(1))->timeout);
        $this->assertSame($timeouts['job'], (int) config('services.woob.job_timeout'));
        $this->assertSame($timeouts['retry'], (int) config('queue.connections.database.retry_after'));
        $this->assertSame($timeouts['claim'], (int) config('services.woob.claim_ttl'));
        $this->assertGreaterThan($timeouts['woob'], $timeouts['job']);
        $this->assertGreaterThan($timeouts['job'], $timeouts['retry']);
        $this->assertGreaterThan($timeouts['retry'], $timeouts['claim']);
    }
}
