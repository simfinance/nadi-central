<?php

namespace Tests\Feature;

use App\Http\Controllers\AgentApprovalController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AgentCoreApprovalTelemetryLifecycleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_agent_core_only_sends_host_telemetry_after_approval_and_stops_when_suspended(): void
    {
        $agentInstanceId = (string) Str::uuid();
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        DB::table('nadi_retention_policies')->insert([
            'id' => (string) Str::uuid(),
            'data_type' => 'telemetry_batches',
            'retention_days' => 30,
            'enabled' => 1,
            'description' => 'Agent Core-only approval lifecycle feature test.',
            'updated_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $enrollment = $this->postJson('/api/v1/nadi/agent/enroll', [
            'request_id' => (string) Str::uuid(),
            'server' => [
                'hostname' => 'nadi-core-lifecycle-' . Str::uuid(),
                'ip_address' => '127.0.0.1',
                'os_name' => 'Ubuntu',
                'os_version' => '24.04',
                'architecture' => 'x86_64',
            ],
            'agent' => [
                'agent_instance_id' => $agentInstanceId,
                'agent_version' => '1.0.0',
                'protocol_version' => '1.0',
                'core_installed' => true,
            ],
            'applications' => [],
        ]);

        $enrollment
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.agent_instance_id', $agentInstanceId)
            ->assertJsonPath('data.agent_status', 'pending')
            ->assertJsonPath('data.installation_state', 'installed')
            ->assertJsonPath('data.applications', []);

        $pendingPoll = $this->postJson('/api/v1/nadi/agent/control/poll', [
            'agent_instance_id' => $agentInstanceId,
        ]);

        $pendingPoll
            ->assertOk()
            ->assertJsonPath('data.agent.status', 'pending')
            ->assertJsonPath('data.agent.installation_state', 'installed')
            ->assertJsonPath('data.applications', []);

        $pendingBatch = $this->makeHostTelemetryBatch($agentInstanceId);

        $this->postJson(
            '/api/v1/nadi/agent/telemetry/batches',
            $pendingBatch
        )->assertForbidden();

        $this->assertDatabaseMissing('nadi_telemetry_batches', [
            'batch_id' => $pendingBatch['batch_id'],
        ]);

        $agentId = $enrollment->json('data.agent_id');

        $this->actingAs(User::factory()->create([
            'username' => 'nadi-core-admin-' . Str::random(12),
        ]));

        $approvalPage = app(AgentApprovalController::class)->index();
        $agentRows = $approvalPage->getData()['agents'];
        $coreOnlyAgent = $agentRows->firstWhere('id', $agentId);

        $this->assertNotNull($coreOnlyAgent);
        $this->assertSame(0, $coreOnlyAgent->applications_count);

        $approvalResponse = app(AgentApprovalController::class)
            ->approve($agentId);

        $this->assertSame(
            route('management.agent-approvals'),
            $approvalResponse->getTargetUrl()
        );

        $approvedPoll = $this->postJson('/api/v1/nadi/agent/control/poll', [
            'agent_instance_id' => $agentInstanceId,
        ]);

        $approvedPoll
            ->assertOk()
            ->assertJsonPath('data.agent.status', 'approved')
            ->assertJsonPath('data.agent.installation_state', 'installed')
            ->assertJsonPath('data.applications', []);

        $approvedBatch = $this->makeHostTelemetryBatch($agentInstanceId);

        $accepted = $this->postJson(
            '/api/v1/nadi/agent/telemetry/batches',
            $approvedBatch
        );

        $accepted
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.record_count', 2)
            ->assertJsonPath('data.accepted_count', 2)
            ->assertJsonPath('data.rejected_count', 0);

        $this->assertDatabaseHas('nadi_telemetry_batches', [
            'batch_id' => $approvedBatch['batch_id'],
            'batch_status' => 'accepted',
            'record_count' => 2,
            'accepted_count' => 2,
        ]);

        $this->assertDatabaseHas('nadi_telemetry_records', [
            'record_id' => $approvedBatch['records'][0]['record_id'],
            'application_id' => null,
        ]);

        $this->assertDatabaseHas('nadi_telemetry_records', [
            'record_id' => $approvedBatch['records'][1]['record_id'],
            'application_id' => null,
        ]);

        $suspensionResponse = app(AgentApprovalController::class)
            ->suspend($agentId);

        $this->assertSame(
            route('management.agent-approvals'),
            $suspensionResponse->getTargetUrl()
        );

        $suspendedPoll = $this->postJson('/api/v1/nadi/agent/control/poll', [
            'agent_instance_id' => $agentInstanceId,
        ]);

        $suspendedPoll
            ->assertOk()
            ->assertJsonPath('data.agent.status', 'suspended')
            ->assertJsonPath('data.agent.installation_state', 'installed');

        $suspendedBatch = $this->makeHostTelemetryBatch($agentInstanceId);

        $this->postJson(
            '/api/v1/nadi/agent/telemetry/batches',
            $suspendedBatch
        )->assertForbidden();

        $this->assertDatabaseMissing('nadi_telemetry_batches', [
            'batch_id' => $suspendedBatch['batch_id'],
        ]);
    }

    private function makeHostTelemetryBatch(string $agentInstanceId): array
    {
        $observedAt = now('UTC')->toIso8601String();

        return [
            'protocol_version' => '1.0',
            'batch_id' => (string) Str::uuid(),
            'agent_instance_id' => $agentInstanceId,
            'sent_at' => $observedAt,
            'records' => [
                [
                    'record_id' => (string) Str::uuid(),
                    'stream' => 'server_metrics',
                    'sequence' => 1,
                    'observed_at' => $observedAt,
                    'collected_at' => $observedAt,
                    'application_id' => null,
                    'metric_set' => 'system',
                    'data' => [
                        'cpu_percent' => 12.5,
                        'memory_used_bytes' => 1048576,
                    ],
                ],
                [
                    'record_id' => (string) Str::uuid(),
                    'stream' => 'nginx_metrics',
                    'sequence' => 2,
                    'observed_at' => $observedAt,
                    'collected_at' => $observedAt,
                    'application_id' => null,
                    'metric_set' => 'nginx',
                    'data' => [
                        'active_connections' => 3,
                        'requests_per_second' => 1.5,
                    ],
                ],
            ],
        ];
    }
}
