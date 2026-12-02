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
        config([
            'nadi.telemetry_outbox.agent_replay_horizon_hours' => 72,
        ]);

        $fixture = $this->createBatchFixture();
        $this->createOutbox($fixture['batch_id'], 'retry_wait');
        $this->createPolicy('telemetry_batches', 30);

        $result = app(TelemetryRetentionCleanupService::class)->run();

        $this->assertSame(0, $result['telemetry_batches']['deleted']);

        $this->assertDatabaseHas('nadi_telemetry_batches', [
            'id' => $fixture['batch_id'],
        ]);
    }

    public function test_scheduled_cleanup_preserves_batch_referenced_by_delivered_outbox_evidence(): void
    {
        config([
            'nadi.telemetry_outbox.agent_replay_horizon_hours' => 72,
        ]);

        $fixture = $this->createBatchFixture();
        $expired = now('UTC')->subDays(45)->format('Y-m-d H:i:s.u');

        $this->createOutbox(
            $fixture['batch_id'],
            'delivered',
            $expired
        );
        $this->createPolicy('telemetry_batches', 30);

        $result = app(TelemetryRetentionCleanupService::class)->run();

        $this->assertSame(0, $result['telemetry_batches']['eligible']);
        $this->assertSame(0, $result['telemetry_batches']['deleted']);

        $this->assertDatabaseHas('nadi_telemetry_batches', [
            'id' => $fixture['batch_id'],
        ]);

        $this->assertDatabaseHas('nadi_telemetry_outbox', [
            'batch_id' => $fixture['batch_id'],
            'status' => 'delivered',
        ]);
    }

    public function test_scheduled_cleanup_preserves_telemetry_record_while_delivery_is_pending(): void
    {
        $expired = now('UTC')->subDays(45)->format('Y-m-d H:i:s.u');
        $fixture = $this->createBatchFixture(true, $expired);

        $this->createOutbox($fixture['batch_id'], 'retry_wait');
        $this->createPolicy('telemetry_records', 30);

        $result = app(TelemetryRetentionCleanupService::class)->run();

        $this->assertSame(0, $result['telemetry_records']['eligible']);
        $this->assertSame(0, $result['telemetry_records']['deleted']);

        $this->assertDatabaseHas('nadi_telemetry_records', [
            'id' => $fixture['record_id'],
        ]);
    }

    public function test_scheduled_cleanup_preserves_telemetry_record_until_terminal_delivery_retention_elapses(): void
    {
        $expired = now('UTC')->subDays(45)->format('Y-m-d H:i:s.u');
        $fixture = $this->createBatchFixture(true, $expired);
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        $this->createOutbox(
            $fixture['batch_id'],
            'delivered',
            $now
        );
        $this->createPolicy('telemetry_records', 30);

        $result = app(TelemetryRetentionCleanupService::class)->run();

        $this->assertSame(0, $result['telemetry_records']['eligible']);
        $this->assertSame(0, $result['telemetry_records']['deleted']);

        $this->assertDatabaseHas('nadi_telemetry_records', [
            'id' => $fixture['record_id'],
        ]);
    }

    public function test_scheduled_cleanup_can_prune_records_after_terminal_delivery_retention_elapses(): void
    {
        $expired = now('UTC')->subDays(45)->format('Y-m-d H:i:s.u');
        $fixture = $this->createBatchFixture(true, $expired);

        $this->createOutbox(
            $fixture['batch_id'],
            'delivered',
            $expired
        );
        $this->createPolicy('telemetry_records', 30);

        $result = app(TelemetryRetentionCleanupService::class)->run();

        $this->assertSame(1, $result['telemetry_records']['eligible']);
        $this->assertSame(1, $result['telemetry_records']['deleted']);

        $this->assertDatabaseMissing('nadi_telemetry_records', [
            'id' => $fixture['record_id'],
        ]);
    }

    public function test_terminal_outbox_and_batch_cleanup_require_an_explicit_agent_replay_horizon(): void
    {
        config([
            'nadi.telemetry_outbox.agent_replay_horizon_hours' => null,
        ]);

        $fixture = $this->createBatchFixture();
        $expired = now('UTC')->subDays(45)->format('Y-m-d H:i:s.u');

        $this->createOutbox(
            $fixture['batch_id'],
            'delivered',
            $expired
        );
        $this->createPolicy('telemetry_outbox', 30);
        $this->createPolicy('telemetry_batches', 30);

        $result = app(TelemetryRetentionCleanupService::class)->run();

        $this->assertSame(
            'blocked_missing_agent_replay_horizon',
            $result['telemetry_outbox']['status']
        );

        $this->assertSame(
            'blocked_missing_agent_replay_horizon',
            $result['telemetry_batches']['status']
        );

        $this->assertDatabaseHas('nadi_telemetry_outbox', [
            'batch_id' => $fixture['batch_id'],
            'status' => 'delivered',
        ]);

        $this->assertDatabaseHas('nadi_telemetry_batches', [
            'id' => $fixture['batch_id'],
        ]);
    }

    public function test_terminal_outbox_is_pruned_before_its_unreferenced_batch_after_replay_horizon(): void
    {
        config([
            'nadi.telemetry_outbox.agent_replay_horizon_hours' => 72,
        ]);

        $fixture = $this->createBatchFixture();
        $expired = now('UTC')->subDays(45)->format('Y-m-d H:i:s.u');

        $this->createOutbox(
            $fixture['batch_id'],
            'delivered',
            $expired
        );
        $this->createPolicy('telemetry_outbox', 30);
        $this->createPolicy('telemetry_batches', 30);

        $result = app(TelemetryRetentionCleanupService::class)->run();

        $this->assertSame(1, $result['telemetry_outbox']['deleted']);
        $this->assertSame(1, $result['telemetry_batches']['deleted']);

        $this->assertDatabaseMissing('nadi_telemetry_outbox', [
            'batch_id' => $fixture['batch_id'],
        ]);

        $this->assertDatabaseMissing('nadi_telemetry_batches', [
            'id' => $fixture['batch_id'],
        ]);
    }

    public function test_outbox_cleanup_is_blocked_when_policy_is_shorter_than_agent_replay_horizon(): void
    {
        config([
            'nadi.telemetry_outbox.agent_replay_horizon_hours' => 72,
        ]);

        $fixture = $this->createBatchFixture();
        $expired = now('UTC')->subDays(45)->format('Y-m-d H:i:s.u');

        $this->createOutbox(
            $fixture['batch_id'],
            'delivered',
            $expired
        );
        $this->createPolicy('telemetry_outbox', 1);

        $result = app(TelemetryRetentionCleanupService::class)->run();

        $this->assertSame(
            'blocked_retention_shorter_than_agent_replay_horizon',
            $result['telemetry_outbox']['status']
        );

        $this->assertDatabaseHas('nadi_telemetry_outbox', [
            'batch_id' => $fixture['batch_id'],
            'status' => 'delivered',
        ]);
    }

    public function test_quarantined_outbox_is_terminal_and_can_be_pruned_after_approved_retention(): void
    {
        config([
            'nadi.telemetry_outbox.agent_replay_horizon_hours' => 72,
        ]);

        $fixture = $this->createBatchFixture();
        $expired = now('UTC')->subDays(45)->format('Y-m-d H:i:s.u');

        $this->createOutbox(
            $fixture['batch_id'],
            'quarantined',
            $expired
        );
        $this->createPolicy('telemetry_outbox', 30);

        $result = app(TelemetryRetentionCleanupService::class)->run();

        $this->assertSame(1, $result['telemetry_outbox']['deleted']);

        $this->assertDatabaseMissing('nadi_telemetry_outbox', [
            'batch_id' => $fixture['batch_id'],
        ]);
    }

    public function test_invalid_agent_replay_horizon_blocks_batch_cleanup(): void
    {
        config([
            'nadi.telemetry_outbox.agent_replay_horizon_hours' => 'invalid',
        ]);

        $fixture = $this->createBatchFixture();
        $this->createPolicy('telemetry_batches', 30);

        $result = app(TelemetryRetentionCleanupService::class)->run();

        $this->assertSame(
            'blocked_invalid_agent_replay_horizon',
            $result['telemetry_batches']['status']
        );

        $this->assertDatabaseHas('nadi_telemetry_batches', [
            'id' => $fixture['batch_id'],
        ]);
    }

    private function createBatchFixture(
        bool $withRecord = false,
        ?string $recordCreatedAt = null
    ): array {
        $serverId = (string) Str::uuid();
        $agentId = (string) Str::uuid();
        $batchId = (string) Str::uuid();
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        $expired = now('UTC')->subDays(45)->format('Y-m-d H:i:s.u');

        DB::table('nadi_servers')->insert([
            'id' => $serverId,
            'hostname' => 'nadi-retention-' . Str::uuid(),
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
            'payload_hash' => hash('sha256', $batchId),
            'sent_at' => $expired,
            'received_at' => $expired,
            'batch_status' => 'accepted',
            'record_count' => $withRecord ? 1 : 0,
            'created_at' => $expired,
        ]);

        $fixture = [
            'batch_id' => $batchId,
        ];

        if (!$withRecord)
        {
            return $fixture;
        }

        $streamId = (string) Str::uuid();
        $recordId = (string) Str::uuid();

        DB::table('nadi_telemetry_streams')->insert([
            'id' => $streamId,
            'agent_id' => $agentId,
            'application_id' => null,
            'stream_key' => hash('sha256', $streamId),
            'stream_name' => 'server_metrics',
            'source' => 'agent',
            'last_contiguous_sequence' => 1,
            'max_sequence_seen' => 1,
            'last_observed_at' => $expired,
            'last_received_at' => $expired,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('nadi_telemetry_records')->insert([
            'id' => $recordId,
            'batch_id' => $batchId,
            'stream_id' => $streamId,
            'agent_id' => $agentId,
            'application_id' => null,
            'record_id' => (string) Str::uuid(),
            'sequence' => 1,
            'observed_at' => $expired,
            'collected_at' => $expired,
            'data' => json_encode([
                'cpu_percent' => 25.5,
            ], JSON_THROW_ON_ERROR),
            'created_at' => $recordCreatedAt ?? $expired,
        ]);

        $fixture['record_id'] = $recordId;

        return $fixture;
    }

    private function createOutbox(
        string $batchId,
        string $status,
        ?string $terminalAt = null
    ): void {
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        $data = [
            'id' => (string) Str::uuid(),
            'batch_id' => $batchId,
            'backend' => 'prometheus',
            'payload' => json_encode([
                'protocol_version' => 1,
                'records' => [],
            ], JSON_THROW_ON_ERROR),
            'status' => $status,
            'attempts' => 1,
            'max_attempts' => 12,
            'available_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if ($status === 'delivered')
        {
            $data['delivered_at'] = $terminalAt ?? $now;
        }

        if ($status === 'quarantined')
        {
            $data['quarantined_at'] = $terminalAt ?? $now;
        }

        DB::table('nadi_telemetry_outbox')->insert($data);
    }

    private function createPolicy(
        string $dataType,
        int $retentionDays
    ): void {
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        DB::table('nadi_retention_policies')->insert([
            'id' => (string) Str::uuid(),
            'data_type' => $dataType,
            'retention_days' => $retentionDays,
            'enabled' => 1,
            'description' => 'Retention safety test.',
            'updated_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
