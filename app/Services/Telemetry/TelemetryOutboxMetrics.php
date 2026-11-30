<?php

namespace App\Services\Telemetry;

use Illuminate\Support\Facades\DB;

class TelemetryOutboxMetrics
{
    public function render(): string
    {
        $states = [
            'pending',
            'processing',
            'retry_wait',
            'delivered',
            'quarantined',
        ];

        $lines = [
            '# HELP nadi_telemetry_outbox_deliveries Number of telemetry outbox deliveries by backend and state.',
            '# TYPE nadi_telemetry_outbox_deliveries gauge',
        ];

        $counts = DB::table('nadi_telemetry_outbox')
            ->select('backend', 'status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('backend', 'status')
            ->get()
            ->keyBy(function ($row)
            {
                return $row->backend . ':' . $row->status;
            });

        foreach (['prometheus', 'loki'] as $backend)
        {
            foreach ($states as $state)
            {
                $countRow = $counts->get($backend . ':' . $state);
                $total = (int) ($countRow->total ?? 0);

                $lines[] = sprintf(
                    'nadi_telemetry_outbox_deliveries{backend="%s",state="%s"} %d',
                    $backend,
                    $state,
                    $total
                );
            }
        }

        $lines[] = '# HELP nadi_telemetry_outbox_oldest_pending_age_seconds Age of the oldest pending/retry delivery.';
        $lines[] = '# TYPE nadi_telemetry_outbox_oldest_pending_age_seconds gauge';

        $oldest = DB::table('nadi_telemetry_outbox')
            ->whereIn('status', ['pending', 'retry_wait', 'processing'])
            ->selectRaw('backend, MIN(created_at) AS oldest_created_at')
            ->groupBy('backend')
            ->get()
            ->keyBy('backend');

        foreach (['prometheus', 'loki'] as $backend)
        {
            $oldestRow = $oldest->get($backend);
            $createdAt = $oldestRow->oldest_created_at ?? null;
            $age = $createdAt === null
                ? 0
                : max(0, now('UTC')->timestamp - strtotime($createdAt . ' UTC'));

            $lines[] = sprintf(
                'nadi_telemetry_outbox_oldest_pending_age_seconds{backend="%s"} %d',
                $backend,
                $age
            );
        }

        return implode("\n", $lines) . "\n";
    }
}
