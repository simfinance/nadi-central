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
            ->selectRaw('backend, status, COUNT(*) AS total')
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
                '%s | %s | %d',
                $row->backend,
                $row->status,
                $row->total
            ));
        }

        return self::SUCCESS;
    }
}
