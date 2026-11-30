<?php

namespace Tests\Feature;

use App\Services\Telemetry\TelemetryOutboxDispatcher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TelemetryOutboxDispatcherTest extends TestCase
{
    use DatabaseTransactions;

    public function test_worker_claims_due_rows_and_assigns_a_lease(): void
    {
        $id = $this->insertDelivery();
        $claimed = app(TelemetryOutboxDispatcher::class)->claim('prometheus');

        $this->assertCount(1, $claimed);
        $this->assertSame($id, $claimed[0]->id);
        $this->assertNotEmpty($claimed[0]->lease_token);

        $this->assertDatabaseHas('nadi_telemetry_outbox', [
            'id' => $id,
            'status' => 'processing',
            'attempts' => 1,
        ]);
    }

    public function test_expired_lease_is_recovered_and_reclaimed(): void
    {
        $id = $this->insertDelivery();

        DB::table('nadi_telemetry_outbox')
            ->where('id', $id)
            ->update([
                'status' => 'processing',
                'attempts' => 1,
                'lease_token' => (string) Str::uuid(),
                'lease_expires_at' => now('UTC')->subMinute(),
                'first_attempted_at' => now('UTC')->subMinutes(2),
            ]);

        $claimed = app(TelemetryOutboxDispatcher::class)->claim('prometheus');

        $this->assertCount(1, $claimed);
        $this->assertSame($id, $claimed[0]->id);
    }

    public function test_expired_lease_recovery_is_bounded_by_claim_limit(): void
    {
        $firstId = $this->insertDelivery();
        $secondId = $this->insertDelivery();
        $thirdId = $this->insertDelivery();

        foreach ([$firstId, $secondId, $thirdId] as $index => $id)
        {
            DB::table('nadi_telemetry_outbox')
                ->where('id', $id)
                ->update([
                    'status' => 'processing',
                    'attempts' => 1,
                    'lease_token' => (string) Str::uuid(),
                    'lease_expires_at' => now('UTC')->subMinutes(3 - $index),
                    'first_attempted_at' => now('UTC')->subMinutes(5),
                ]);
        }

        $claimed = app(TelemetryOutboxDispatcher::class)->claim(
            'prometheus',
            2
        );

        $this->assertCount(2, $claimed);
        $this->assertSame(
            1,
            DB::table('nadi_telemetry_outbox')
                ->where('id', $thirdId)
                ->where('status', 'processing')
                ->count()
        );
        $this->assertSame(
            2,
            DB::table('nadi_telemetry_outbox')
                ->whereIn('id', [$firstId, $secondId])
                ->where('status', 'processing')
                ->count()
        );
    }

    public function test_retryable_failure_is_scheduled_and_terminal_failure_quarantined(): void
    {
        $id = $this->insertDelivery();
        $dispatcher = app(TelemetryOutboxDispatcher::class);
        $claimed = $dispatcher->claim('prometheus');

        $this->assertTrue($dispatcher->fail(
            $id,
            $claimed[0]->lease_token,
            'backend_unavailable',
            'Backend returned an internal error.',
            true,
            503
        ));

        $this->assertSame(
            'retry_wait',
            DB::table('nadi_telemetry_outbox')
                ->where('id', $id)
                ->value('status')
        );

        DB::table('nadi_telemetry_outbox')
            ->where('id', $id)
            ->update([
                'available_at' => now('UTC')->subSecond(),
            ]);

        $claimedAgain = $dispatcher->claim('prometheus');

        $this->assertCount(1, $claimedAgain);

        $this->assertTrue($dispatcher->fail(
            $id,
            $claimedAgain[0]->lease_token,
            'invalid_payload',
            'Backend rejected the payload.',
            false,
            400
        ));

        $this->assertSame(
            'quarantined',
            DB::table('nadi_telemetry_outbox')
                ->where('id', $id)
                ->value('status')
        );
    }

    public function test_expired_lease_past_retry_age_is_quarantined(): void
    {
        config([
            'nadi.telemetry_outbox.max_retry_age_hours' => 1,
        ]);

        $id = $this->insertDelivery();

        DB::table('nadi_telemetry_outbox')
            ->where('id', $id)
            ->update([
                'status' => 'processing',
                'attempts' => 1,
                'lease_token' => (string) Str::uuid(),
                'lease_expires_at' => now('UTC')->subMinute(),
                'first_attempted_at' => now('UTC')->subHours(2),
            ]);

        $claimed = app(TelemetryOutboxDispatcher::class)->claim('prometheus');

        $this->assertSame([], $claimed);
        $this->assertSame(
            'quarantined',
            DB::table('nadi_telemetry_outbox')
                ->where('id', $id)
                ->value('status')
        );
        $this->assertSame(
            'lease_expired',
            DB::table('nadi_telemetry_outbox')
                ->where('id', $id)
                ->value('last_error_code')
        );
    }

    public function test_failure_cannot_mutate_delivery_after_lease_expiry(): void
    {
        $id = $this->insertDelivery();
        $dispatcher = app(TelemetryOutboxDispatcher::class);
        $claimed = $dispatcher->claim('prometheus');

        DB::table('nadi_telemetry_outbox')
            ->where('id', $id)
            ->update([
                'lease_expires_at' => now('UTC')->subSecond(),
            ]);

        $this->assertFalse($dispatcher->fail(
            $id,
            $claimed[0]->lease_token,
            'backend_unavailable',
            'Backend returned an internal error.',
            true,
            503
        ));

        $this->assertSame(
            'processing',
            DB::table('nadi_telemetry_outbox')
                ->where('id', $id)
                ->value('status')
        );
        $this->assertNull(
            DB::table('nadi_telemetry_outbox')
                ->where('id', $id)
                ->value('last_error_code')
        );
    }

    public function test_exhausted_expired_lease_is_quarantined(): void
    {
        config([
            'nadi.telemetry_outbox.max_attempts' => 1,
        ]);

        $id = $this->insertDelivery();

        DB::table('nadi_telemetry_outbox')
            ->where('id', $id)
            ->update([
                'status' => 'processing',
                'attempts' => 1,
                'max_attempts' => 1,
                'lease_token' => (string) Str::uuid(),
                'lease_expires_at' => now('UTC')->subMinute(),
                'first_attempted_at' => now('UTC')->subMinutes(2),
            ]);

        $claimed = app(TelemetryOutboxDispatcher::class)->claim('prometheus');

        $this->assertSame([], $claimed);
        $this->assertSame(
            'quarantined',
            DB::table('nadi_telemetry_outbox')
                ->where('id', $id)
                ->value('status')
        );
    }

    public function test_stale_lease_token_cannot_complete_delivery(): void
    {
        $id = $this->insertDelivery();
        app(TelemetryOutboxDispatcher::class)->claim('prometheus');

        $this->assertFalse(app(TelemetryOutboxDispatcher::class)->acknowledge(
            $id,
            (string) Str::uuid(),
            204,
            10
        ));

        $this->assertSame(
            'processing',
            DB::table('nadi_telemetry_outbox')
                ->where('id', $id)
                ->value('status')
        );
    }

    private function insertDelivery(): string
    {
        $batchId = (string) Str::uuid();
        $agentId = (string) Str::uuid();
        $serverId = (string) Str::uuid();

        DB::table('nadi_servers')->insert([
            'id' => $serverId,
            'hostname' => 'outbox-test',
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

        $deliveryId = (string) Str::uuid();

        DB::table('nadi_telemetry_outbox')->insert([
            'id' => $deliveryId,
            'batch_id' => $batchId,
            'backend' => 'prometheus',
            'payload' => json_encode([
                'server_id' => $serverId,
                'agent_id' => $agentId,
                'records' => [],
            ], JSON_THROW_ON_ERROR),
            'status' => 'pending',
            'attempts' => 0,
            'max_attempts' => 12,
            'available_at' => now('UTC')->subSecond(),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return $deliveryId;
    }
}
