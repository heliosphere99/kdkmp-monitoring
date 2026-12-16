<?php

namespace App\Exceptions;

use Carbon\CarbonInterface;
use RuntimeException;

class GeminiQuotaExhaustedException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly CarbonInterface $exhaustedUntil,
        public readonly string $remainingHhMm,
        public readonly string $resetTimeWib,
        public readonly string $reason = 'RESOURCE_EXHAUSTED'
    ) {
        parent::__construct($message, 429);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'ok' => false,
            'quota_exhausted' => true,
            'ai_enabled' => false,
            'message' => $this->getMessage(),
            'reason' => $this->reason,
            'exhausted_until_iso' => $this->exhaustedUntil->toIso8601String(),
            'reset_time_wib' => $this->resetTimeWib,
            'remaining_hhmm' => $this->remainingHhMm,
        ];
    }
}
