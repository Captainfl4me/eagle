<?php

namespace App\Support;

class BankSyncTimeouts
{
    public static function fromEnvironment(): array
    {
        $retry = env('DB_QUEUE_RETRY_AFTER');
        $claim = env('WOOB_CLAIM_TTL');

        return self::calculate(
            (int) env('WOOB_TIMEOUT', 480),
            $retry === null ? null : (int) $retry,
            $claim === null ? null : (int) $claim,
        );
    }

    public static function calculate(int $woob, ?int $retry = null, ?int $claim = null): array
    {
        $job = $woob + 60;
        $retry = max($retry ?? 0, $job + 60);
        $claim = max($claim ?? 0, $retry + 60);

        return [
            'woob' => $woob,
            'job' => $job,
            'retry' => $retry,
            'claim' => $claim,
        ];
    }
}
