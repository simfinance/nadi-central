<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class TelemetryOutboxHealthCommand extends Command
{
    protected $signature = 'nadi:telemetry-outbox:health';

    protected $description = 'Display sanitized telemetry outbox delivery health.';

    public function handle(): int
    {
        $rows = DB::table('nadi_telemetry_outbox')
            ->selectRaw(
                'backend, status, COUNT(*) AS total, MIN(created_at) AS oldest_created_at'
            )
            ->groupBy('backend', 'status')
            ->orderBy('backend')
            ->orderBy('status')
            ->get();

        if ($rows->isEmpty())
        {
            $this->info('No telemetry backend deliveries are queued.');

            return self::SUCCESS;
        }

        foreach ($rows as $row)
        {
            $this->line(sprintf(
                '%s | %s | %d | oldest=%s',
                $row->backend,
                $row->status,
                $row->total,
                $row->oldest_created_at
            ));
        }

        return self::SUCCESS;
    }
}
