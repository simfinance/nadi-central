<?php

namespace App\Console\Commands;

use App\Services\Nadi\TelemetryRetentionService;
use Illuminate\Console\Command;
use Throwable;

class TelemetryRetentionCommand extends Command
{
    protected $signature = 'nadi:telemetry:prune';

    protected $description = 'Run the authoritative NADI telemetry retention cleanup service.';

    public function handle(
        TelemetryRetentionService $service
    ): int
    {
        try
        {
            $result = $service->prune();

            if ($result['status'] === 'skipped')
            {
                $this->info($result['message']);

                return self::SUCCESS;
            }

            $this->info($result['message']);

            foreach ($result['results'] as $dataType => $policyResult)
            {
                $this->line(sprintf(
                    '%s | %s | Eligible: %d | Deleted: %d',
                    $dataType,
                    $policyResult['status'],
                    $policyResult['eligible'] ?? 0,
                    $policyResult['deleted'] ?? 0
                ));
            }

            return self::SUCCESS;
        }
        catch (Throwable $exception)
        {
            report($exception);

            $this->error(
                'Telemetry retention cleanup failed.'
            );

            return self::FAILURE;
        }
    }
}
