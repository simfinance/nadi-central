<?php

namespace Tests\Feature;

use App\Services\Telemetry\TelemetryOutboxMetrics;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TelemetryOutboxMetricsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_outbox_metrics_report_backend_delivery_counts_without_payloads(): void
    {
        $batchId = (string) Str::uuid();
        $serverId = (string) Str::uuid();
        $agentId = (string) Str::uuid();

        DB::table('nadi_servers')->insert([
            'id' => $serverId,
            'hostname' => 'outbox-metrics-test',
            'status' => 'registered',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        DB::table('nadi_agents')->insert([
            'id' => $agentId,
            'server_id' => $serverId,
            'agent_instance_id' => (string) Str::uuid(),
            'installation_state' => 'installed',
            'status' => 'registered',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        DB::table('nadi_telemetry_batches')->insert([
            'id' => $batchId,
            'agent_id' => $agentId,
            'batch_id' => (string) Str::uuid(),
            'protocol_version' => '1',
            'payload_hash' => str_repeat('a', 64),
            'sent_at' => now('UTC'),
            'received_at' => now('UTC'),
            'batch_status' => 'accepted',
            'record_count' => 1,
            'created_at' => now('UTC'),
        ]);

        DB::table('nadi_telemetry_outbox')->insert([
            'id' => (string) Str::uuid(),
            'batch_id' => $batchId,
            'backend' => 'prometheus',
            'payload' => json_encode([
                'records' => [],
                'sensitive' => 'must-not-be-exported',
            ], JSON_THROW_ON_ERROR),
            'status' => 'retry_wait',
            'attempts' => 1,
            'max_attempts' => 12,
            'available_at' => now('UTC'),
            'created_at' => now('UTC')->subMinutes(3),
            'updated_at' => now('UTC'),
        ]);

        $metrics = app(TelemetryOutboxMetrics::class)->render();

        $this->assertStringContainsString(
            'nadi_telemetry_outbox_deliveries{backend="prometheus",state="retry_wait"} 1',
            $metrics
        );
        $this->assertStringContainsString(
            'nadi_telemetry_outbox_oldest_pending_age_seconds{backend="prometheus"}',
            $metrics
        );
        $this->assertStringNotContainsString('must-not-be-exported', $metrics);
    }
}
