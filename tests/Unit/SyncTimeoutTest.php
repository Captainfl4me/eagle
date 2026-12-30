<?php

namespace Tests\Unit;

use App\Jobs\SyncBankAccount;
use Tests\TestCase;

class SyncTimeoutTest extends TestCase
{
    public function test_timeout_defaults_leave_room_for_strong_authentication(): void
    {
        $woob = (int) config('services.woob.timeout');
        $job = (new SyncBankAccount(1))->timeout;
        $retry = (int) config('queue.connections.database.retry_after');
        $claim = (int) config('services.woob.claim_ttl');

        $this->assertSame(480, $woob);
        $this->assertSame(540, $job);
        $this->assertSame(600, $retry);
        $this->assertSame(660, $claim);
        $this->assertGreaterThan(300, $woob);
        $this->assertGreaterThan($woob, $job);
        $this->assertGreaterThan($job, $retry);
        $this->assertGreaterThan($retry, $claim);
    }
}
