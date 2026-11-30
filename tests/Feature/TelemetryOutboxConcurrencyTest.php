<?php

namespace Tests\Feature;

use App\Services\Telemetry\TelemetryOutboxDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TelemetryOutboxConcurrencyTest extends TestCase
{
    public function test_worker_skips_a_delivery_locked_by_another_worker(): void
    {
        $connectionName = 'nadi_outbox_concurrency';
        $connectionConfig = config(
            'database.connections.' . DB::getDefaultConnection()
        );

        config([
            'database.connections.' . $connectionName => $connectionConfig,
        ]);

        DB::purge($connectionName);

        $first = $this->insertDelivery();
        $second = $this->insertDelivery();

        $now = now('UTC');

        DB::table('nadi_telemetry_outbox')
            ->where('id', $first['delivery_id'])
            ->update([
                'available_at' => $now->copy()->subSeconds(2),
                'created_at' => $now->copy()->subSeconds(2),
            ]);

        DB::table('nadi_telemetry_outbox')
            ->where('id', $second['delivery_id'])
            ->update([
                'available_at' => $now->copy()->subSecond(),
                'created_at' => $now->copy()->subSecond(),
            ]);

        $concurrentConnection = DB::connection($connectionName);

        try
        {
            $concurrentConnection->beginTransaction();

            $lockedRow = $concurrentConnection
                ->table('nadi_telemetry_outbox')
                ->where('id', $first['delivery_id'])
                ->lockForUpdate()
                ->first();

            $this->assertNotNull($lockedRow);

            $claimed = app(TelemetryOutboxDispatcher::class)->claim(
                'prometheus',
                1
            );

            $this->assertCount(1, $claimed);
            $this->assertSame($second['delivery_id'], $claimed[0]->id);

            $this->assertSame(
                'pending',
                $concurrentConnection
                    ->table('nadi_telemetry_outbox')
                    ->where('id', $first['delivery_id'])
                    ->value('status')
            );
        }
        finally
        {
            if ($concurrentConnection->transactionLevel() > 0)
            {
                $concurrentConnection->rollBack();
            }

            $this->deleteDeliveryFixtures([
                $first,
                $second,
            ]);

            DB::purge($connectionName);
        }
    }

    private function insertDelivery(): array
    {
        $batchId = (string) Str::uuid();
        $agentId = (string) Str::uuid();
        $serverId = (string) Str::uuid();
        $deliveryId = (string) Str::uuid();

        DB::table('nadi_servers')->insert([
            'id' => $serverId,
            'hostname' => 'outbox-concurrency-test',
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

        return [
            'delivery_id' => $deliveryId,
            'batch_id' => $batchId,
            'agent_id' => $agentId,
            'server_id' => $serverId,
        ];
    }

    private function deleteDeliveryFixtures(array $deliveries): void
    {
        $deliveryIds = array_column($deliveries, 'delivery_id');
        $batchIds = array_column($deliveries, 'batch_id');
        $agentIds = array_column($deliveries, 'agent_id');
        $serverIds = array_column($deliveries, 'server_id');

        DB::table('nadi_telemetry_outbox')
            ->whereIn('id', $deliveryIds)
            ->delete();

        DB::table('nadi_telemetry_batches')
            ->whereIn('id', $batchIds)
            ->delete();

        DB::table('nadi_agents')
            ->whereIn('id', $agentIds)
            ->delete();

        DB::table('nadi_servers')
            ->whereIn('id', $serverIds)
            ->delete();
    }
}
