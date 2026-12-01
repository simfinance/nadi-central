<?php

namespace App\Services\Telemetry;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TelemetryOutboxEnqueuer
{
    private const PROMETHEUS_STREAMS = [
        'server_metrics',
        'application_metrics',
        'database_metrics',
        'queue_metrics',
        'scheduler_metrics',
    ];

    private const LOKI_STREAMS = [
        'nginx_error_logs',
        'application_logs',
    ];

    public function enqueue(
        string $batchInternalId,
        string $batchId,
        string $agentId,
        string $serverId,
        array $records
    ): void
    {
        $metricRecords = [];
        $logRecords = [];

        foreach ($records as $record)
        {
            $stream = (string) ($record['stream'] ?? '');

            if (in_array($stream, self::PROMETHEUS_STREAMS, true))
            {
                $metricRecords[] = $record;

                continue;
            }

            if (
                in_array($stream, self::LOKI_STREAMS, true)
                && TelemetryStreamRegistry::isLog($stream)
                && config('nadi.telemetry.logs_enabled', false)
            )
            {
                $logRecords[] = $record;
            }
        }

        if ($metricRecords !== [])
        {
            $this->insertDelivery(
                $batchInternalId,
                'prometheus',
                [
                    'protocol_version' => 1,
                    'batch_id' => $batchId,
                    'agent_id' => $agentId,
                    'server_id' => $serverId,
                    'records' => $metricRecords,
                ]
            );
        }

        if ($logRecords !== [])
        {
            $this->insertDelivery(
                $batchInternalId,
                'loki',
                [
                    'protocol_version' => 1,
                    'batch_id' => $batchId,
                    'agent_id' => $agentId,
                    'server_id' => $serverId,
                    'records' => $logRecords,
                ]
            );
        }
    }

    private function insertDelivery(
        string $batchInternalId,
        string $backend,
        array $payload
    ): void
    {
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        DB::table('nadi_telemetry_outbox')->insert([
            'id' => (string) Str::uuid(),
            'batch_id' => $batchInternalId,
            'backend' => $backend,
            'payload' => json_encode(
                $payload,
                JSON_THROW_ON_ERROR
            ),
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
