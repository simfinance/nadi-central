<?php

namespace Tests\Feature;

use App\Models\NadiAgent;
use App\Models\NadiServer;
use App\Services\Telemetry\TelemetryAuthorizationService;
use App\Services\Telemetry\TelemetryIngestionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class AgentTelemetryEndpointTest extends TestCase
{
    use DatabaseTransactions;

    protected NadiAgent $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $server = NadiServer::create([
            'hostname' => 'nadi-endpoint-test-' . Str::uuid(),
            'ip_address' => '127.0.0.1',
            'os_name' => 'Ubuntu',
            'os_version' => '26.04',
            'architecture' => 'x86_64',
            'status' => 'registered',
        ]);

        $this->agent = NadiAgent::create([
            'server_id' => $server->id,
            'agent_instance_id' => (string) Str::uuid(),
            'agent_version' => '1.0.0',
            'protocol_version' => '1',
            'installation_state' => 'installed',
            'status' => 'registered',
        ]);
    }

    public function test_telemetry_endpoint_requires_agent_identity(): void
    {
        $response = $this->postJson(
            '/api/v1/nadi/agent/telemetry/batches',
            []
        );

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([
            'agent_instance_id',
        ]);
    }

    public function test_telemetry_endpoint_rejects_unknown_agent_identity(): void
    {
        $payload = $this->makePayload();
        $payload['agent_instance_id'] = (string) Str::uuid();

        $this->postJson(
            '/api/v1/nadi/agent/telemetry/batches',
            $payload
        )->assertNotFound();
    }

    public function test_telemetry_endpoint_rejects_uninstalled_agent(): void
    {
        DB::table('nadi_agents')
            ->where('id', $this->agent->id)
            ->update([
                'installation_state' => 'uninstalled',
            ]);

        $this->postJson(
            '/api/v1/nadi/agent/telemetry/batches',
            $this->makePayload()
        )->assertNotFound();
    }

    public function test_telemetry_endpoint_accepts_registered_agent_payload(): void
    {
        $payload = $this->makePayload();

        $acknowledgement = [
            'success' => true,
            'batch_id' => $payload['batch_id'],
            'status' => 'accepted',
            'record_count' => 1,
            'accepted_count' => 1,
            'duplicate_count' => 0,
            'rejected_count' => 0,
            'replayed' => false,
        ];

        $authorization = Mockery::mock(TelemetryAuthorizationService::class);
        $authorization->shouldReceive('authorizeAndSanitize')
            ->once()
            ->withArgs(function (array $receivedPayload, NadiAgent $receivedAgent) use ($payload)
            {
                return $receivedPayload === $payload
                    && $receivedAgent->id === $this->agent->id;
            })
            ->andReturn($payload);

        $this->app->instance(TelemetryAuthorizationService::class, $authorization);

        $service = Mockery::mock(TelemetryIngestionService::class);
        $service->shouldReceive('ingest')
            ->once()
            ->withArgs(function (array $receivedPayload, NadiAgent $receivedAgent) use ($payload)
            {
                return $receivedPayload === $payload
                    && $receivedAgent->id === $this->agent->id;
            })
            ->andReturn($acknowledgement);

        $this->app->instance(TelemetryIngestionService::class, $service);

        $this->postJson(
            '/api/v1/nadi/agent/telemetry/batches',
            $payload
        )
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => $acknowledgement,
            ]);
    }

    private function makePayload(): array
    {
        return [
            'protocol_version' => '1.0',
            'batch_id' => (string) Str::uuid(),
            'agent_instance_id' => $this->agent->agent_instance_id,
            'sent_at' => now()->toIso8601String(),
            'records' => [
                [
                    'record_id' => (string) Str::uuid(),
                    'stream' => 'server_metrics',
                    'sequence' => 1,
                    'observed_at' => now()->toIso8601String(),
                    'collected_at' => now()->toIso8601String(),
                    'application_id' => null,
                    'metric_set' => 'system',
                    'data' => [
                        'cpu_percent' => 25.5,
                        'memory_used_bytes' => 1024000,
                    ],
                ],
            ],
        ];
    }
}
