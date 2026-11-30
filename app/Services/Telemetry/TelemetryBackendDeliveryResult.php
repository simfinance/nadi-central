<?php

namespace App\Services\Telemetry;

class TelemetryBackendDeliveryResult
{
    public function __construct(
        public readonly bool $accepted,
        public readonly bool $retryable,
        public readonly ?int $httpStatus = null,
        public readonly string $errorCode = '',
        public readonly string $errorMessage = '',
        public readonly int $durationMilliseconds = 0
    )
    {
    }
}
