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
        $hasEnabledPolicy = false;

        foreach ($results as $dataType => $result)
        {
            $deleted[$dataType] = $result['deleted'] ?? 0;

            if (($result['status'] ?? null) !== 'skipped')
            {
                $hasEnabledPolicy = true;
            }
        }

        return [
            'status' => $hasEnabledPolicy ? 'completed' : 'skipped',
            'message' => $hasEnabledPolicy
                ? 'Telemetry retention cleanup completed using the authoritative cleanup service.'
                : 'No enabled retention policies found.',
            'deleted' => $deleted,
            'results' => $results,
        ];
    }
}
