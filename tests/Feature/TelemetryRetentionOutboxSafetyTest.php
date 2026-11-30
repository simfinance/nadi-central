<?php

namespace Tests\Feature;

use App\Services\TelemetryRetentionCleanupService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TelemetryRetentionOutboxSafetyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_scheduled_cleanup_preserves_batch_while_backend_delivery_is_pending(): void
    {
        $serverId = (string) Str::uuid();
        $agentId = (string) Str::uuid();
        $batchId = (string) Str::uuid();
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        $expired = now('UTC')->subDays(45)->format('Y-m-d H:i:s.u');

        DB::table('nadi_servers')->insert([
            'id' => $serverId,
            'hostname' => 'nadi-retention-outbox-test',
            'status' => 'registered',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('nadi_agents')->insert([
            'id' => $agentId,
            'server_id' => $serverId,
            'agent_instance_id' => (string) Str::uuid(),
            'installation_state' => 'installed',
            'status' => 'registered',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('nadi_telemetry_batches')->insert([
            'id' => $batchId,
            'agent_id' => $agentId,
            'batch_id' => (string) Str::uuid(),
            'protocol_version' => '1',
            'payload_hash' => str_repeat('b', 64),
            'sent_at' => $expired,
            'received_at' => $expired,
            'batch_status' => 'accepted',
            'record_count' => 1,
            'created_at' => $expired,
        ]);

        DB::table('nadi_telemetry_outbox')->insert([
            'id' => (string) Str::uuid(),
            'batch_id' => $batchId,
            'backend' => 'prometheus',
            'payload' => json_encode([
                'protocol_version' => 1,
                'records' => [],
            ], JSON_THROW_ON_ERROR),
            'status' => 'retry_wait',
            'attempts' => 2,
            'max_attempts' => 12,
            'available_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('nadi_retention_policies')->insert([
            'id' => (string) Str::uuid(),
            'data_type' => 'telemetry_batches',
            'retention_days' => 30,
            'enabled' => 1,
            'description' => 'Outbox retention protection test.',
            'updated_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $result = app(TelemetryRetentionCleanupService::class)->run();

        $this->assertSame(
            0,
            $result['telemetry_batches']['deleted']
        );

        $this->assertDatabaseHas('nadi_telemetry_batches', [
            'id' => $batchId,
        ]);
    }

    public function test_scheduled_cleanup_preserves_batch_referenced_by_delivered_outbox_evidence(): void
    {
        $serverId = (string) Str::uuid();
        $agentId = (string) Str::uuid();
        $batchId = (string) Str::uuid();
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        $expired = now('UTC')->subDays(45)->format('Y-m-d H:i:s.u');

        DB::table('nadi_servers')->insert([
            'id' => $serverId,
            'hostname' => 'nadi-retention-delivered-test',
            'status' => 'registered',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('nadi_agents')->insert([
            'id' => $agentId,
            'server_id' => $serverId,
            'agent_instance_id' => (string) Str::uuid(),
            'installation_state' => 'installed',
            'status' => 'registered',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('nadi_telemetry_batches')->insert([
            'id' => $batchId,
            'agent_id' => $agentId,
            'batch_id' => (string) Str::uuid(),
            'protocol_version' => '1',
            'payload_hash' => str_repeat('c', 64),
            'sent_at' => $expired,
            'received_at' => $expired,
            'batch_status' => 'accepted',
            'record_count' => 1,
            'created_at' => $expired,
        ]);

        DB::table('nadi_telemetry_outbox')->insert([
            'id' => (string) Str::uuid(),
            'batch_id' => $batchId,
            'backend' => 'prometheus',
            'payload' => json_encode([
                'protocol_version' => 1,
                'records' => [],
            ], JSON_THROW_ON_ERROR),
            'status' => 'delivered',
            'attempts' => 1,
            'max_attempts' => 12,
            'available_at' => $expired,
            'delivered_at' => $expired,
            'created_at' => $expired,
            'updated_at' => $expired,
        ]);

        DB::table('nadi_retention_policies')->insert([
            'id' => (string) Str::uuid(),
            'data_type' => 'telemetry_batches',
            'retention_days' => 30,
            'enabled' => 1,
            'description' => 'Delivered outbox retention protection test.',
            'updated_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $result = app(TelemetryRetentionCleanupService::class)->run();

        $this->assertSame(
            0,
            $result['telemetry_batches']['eligible']
        );

        $this->assertSame(
            0,
            $result['telemetry_batches']['deleted']
        );

        $this->assertDatabaseHas('nadi_telemetry_batches', [
            'id' => $batchId,
        ]);

        $this->assertDatabaseHas('nadi_telemetry_outbox', [
            'batch_id' => $batchId,
            'status' => 'delivered',
        ]);
    }
}
