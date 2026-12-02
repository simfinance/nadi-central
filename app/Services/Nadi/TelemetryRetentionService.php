<?php

namespace App\Services\Nadi;

use App\Services\TelemetryRetentionCleanupService;

class TelemetryRetentionService
{
    public function __construct(
        private TelemetryRetentionCleanupService $cleanupService
    ) {
    }

    public function prune(): array
    {
        $results = $this->cleanupService->run();
        $deleted = [];

        foreach ($results as $dataType => $result)
        {
            $deleted[$dataType] = $result['deleted'] ?? 0;
        }

        return [
            'status' => 'completed',
            'message' => 'Telemetry retention cleanup completed using the authoritative cleanup service.',
            'deleted' => $deleted,
            'results' => $results,
        ];
    }
}
