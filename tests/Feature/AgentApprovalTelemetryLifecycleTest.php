<?php

namespace Tests\Feature;

use App\Http\Controllers\ApprovalWorkflowController;
use App\Http\Controllers\AgentApprovalController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AgentApprovalTelemetryLifecycleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_agent_registers_pending_and_can_send_telemetry_only_after_admin_approval(): void
    {
        $agentInstanceId = (string) Str::uuid();
        $applicationKey = 'nadi-lifecycle-' . Str::uuid();
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        DB::table('nadi_retention_policies')->insert([
            'id' => (string) Str::uuid(),
            'data_type' => 'telemetry_batches',
            'retention_days' => 30,
            'enabled' => 1,
            'description' => 'Agent approval lifecycle feature test.',
            'updated_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $enrollment = $this->postJson('/api/v1/nadi/agent/enroll', [
            'request_id' => (string) Str::uuid(),
            'server' => [
                'hostname' => 'nadi-lifecycle-' . Str::uuid(),
                'ip_address' => '127.0.0.1',
                'os_name' => 'Ubuntu',
                'os_version' => '24.04',
                'architecture' => 'x86_64',
            ],
            'agent' => [
                'agent_instance_id' => $agentInstanceId,
                'agent_version' => '1.0.0',
                'protocol_version' => '1.0',
            ],
            'applications' => [
                [
                    'application_key' => $applicationKey,
                    'application_name' => 'Lifecycle Test',
                    'environment' => 'testing',
                    'framework_version' => '13',
                    'php_version' => PHP_VERSION,
                    'base_url' => 'https://lifecycle.example.test',
                ],
            ],
        ]);

        $enrollment
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.agent_instance_id', $agentInstanceId)
            ->assertJsonPath('data.agent_status', 'pending')
            ->assertJsonPath('data.applications.0.registration_status', 'pending')
            ->assertJsonPath('data.applications.0.activation_status', 'pending')
            ->assertJsonPath('data.applications.0.monitoring_status', 'dormant');

        $applicationId = $enrollment->json('data.applications.0.application_id');

        $pendingPoll = $this->postJson('/api/v1/nadi/agent/control/poll', [
            'agent_instance_id' => $agentInstanceId,
        ]);

        $pendingPoll
            ->assertOk()
            ->assertJsonPath('data.agent.status', 'pending')
            ->assertJsonPath('data.telemetry.logs_enabled', false)
            ->assertJsonPath('data.applications.0.monitoring_enabled', false);

        $pendingBatch = $this->makeTelemetryBatch(
            $agentInstanceId,
            $applicationId
        );

        $this->postJson(
            '/api/v1/nadi/agent/telemetry/batches',
            $pendingBatch
        )->assertForbidden();

        $this->assertDatabaseMissing('nadi_telemetry_batches', [
            'batch_id' => $pendingBatch['batch_id'],
        ]);

        $registrationId = DB::table('nadi_registrations')
            ->where('application_id', $applicationId)
            ->value('id');

        $this->actingAs(User::factory()->create([
            'username' => 'nadi-admin-' . Str::uuid(),
        ]));

        $approvalResponse = app(ApprovalWorkflowController::class)
            ->approve($registrationId);

        $this->assertSame(
            route('management.approval-workflow'),
            $approvalResponse->getTargetUrl()
        );

        $this->assertDatabaseHas('nadi_agents', [
            'agent_instance_id' => $agentInstanceId,
            'status' => 'pending',
        ]);

        $applicationApprovedPoll = $this->postJson('/api/v1/nadi/agent/control/poll', [
            'agent_instance_id' => $agentInstanceId,
        ]);

        $applicationApprovedPoll
            ->assertOk()
            ->assertJsonPath('data.agent.status', 'pending')
            ->assertJsonPath('data.applications.0.registration_status', 'approved')
            ->assertJsonPath('data.applications.0.monitoring_enabled', true);

        $agentId = $enrollment->json('data.agent_id');
        $agentApprovalResponse = app(AgentApprovalController::class)
            ->approve($agentId);

        $this->assertSame(
            route('management.agent-approvals'),
            $agentApprovalResponse->getTargetUrl()
        );

        $this->assertDatabaseHas('nadi_agents', [
            'agent_instance_id' => $agentInstanceId,
            'status' => 'approved',
        ]);

        $approvedPoll = $this->postJson('/api/v1/nadi/agent/control/poll', [
            'agent_instance_id' => $agentInstanceId,
        ]);

        $approvedPoll
            ->assertOk()
            ->assertJsonPath('data.agent.status', 'approved')
            ->assertJsonPath('data.applications.0.registration_status', 'approved')
            ->assertJsonPath('data.applications.0.activation_status', 'active')
            ->assertJsonPath('data.applications.0.monitoring_status', 'active')
            ->assertJsonPath('data.applications.0.monitoring_enabled', true);

        $approvedBatch = $this->makeTelemetryBatch(
            $agentInstanceId,
            $applicationId
        );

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
            'application_id' => $applicationId,
        ]);

        DB::table('nadi_agents')
            ->where('agent_instance_id', $agentInstanceId)
            ->update([
                'installation_state' => 'uninstalled',
            ]);

        $applicationControl = $this->postJson('/api/v1/nadi/agent/control/poll', [
            'agent_instance_id' => $agentInstanceId,
        ]);

        $applicationControl
            ->assertOk()
            ->assertJsonPath('data.agent.installation_state', 'uninstalled')
            ->assertJsonPath('data.applications.0.monitoring_enabled', true);

        $applicationOnlyBatch = $this->makeTelemetryBatch(
            $agentInstanceId,
            $applicationId
        );

        $applicationOnlyBatch['batch_id'] = (string) Str::uuid();
        $applicationOnlyBatch['records'] = [
            $applicationOnlyBatch['records'][1],
        ];
        $applicationOnlyBatch['records'][0]['record_id'] = (string) Str::uuid();
        $applicationOnlyBatch['records'][0]['sequence'] = 2;

        $applicationAccepted = $this->postJson(
            '/api/v1/nadi/agent/telemetry/batches',
            $applicationOnlyBatch
        );

        $applicationAccepted
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.record_count', 1)
            ->assertJsonPath('data.accepted_count', 1);
    }

    public function test_laravel_application_can_enroll_without_agent_core_installation(): void
    {
        $agentInstanceId = (string) Str::uuid();
        $applicationKey = 'nadi-laravel-only-' . Str::uuid();
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        DB::table('nadi_retention_policies')->insert([
            'id' => (string) Str::uuid(),
            'data_type' => 'telemetry_batches',
            'retention_days' => 30,
            'enabled' => 1,
            'description' => 'Laravel-only enrollment feature test.',
            'updated_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $enrollment = $this->postJson('/api/v1/nadi/agent/enroll', [
            'request_id' => (string) Str::uuid(),
            'server' => [
                'hostname' => 'nadi-laravel-only-' . Str::uuid(),
                'ip_address' => '127.0.0.1',
                'os_name' => 'Ubuntu',
                'os_version' => '24.04',
                'architecture' => 'x86_64',
            ],
            'agent' => [
                'agent_instance_id' => $agentInstanceId,
                'agent_version' => '1.0.0',
                'protocol_version' => '1.0',
                'core_installed' => false,
            ],
            'applications' => [
                [
                    'application_key' => $applicationKey,
                    'application_name' => 'Laravel-only Test',
                    'environment' => 'testing',
                    'framework_version' => '13',
                    'php_version' => PHP_VERSION,
                    'base_url' => 'https://laravel-only.example.test',
                ],
            ],
        ]);

        $enrollment
            ->assertCreated()
            ->assertJsonPath('data.agent_status', 'pending')
            ->assertJsonPath('data.installation_state', 'uninstalled')
            ->assertJsonPath('data.applications.0.registration_status', 'pending');

        $applicationId = $enrollment->json('data.applications.0.application_id');
        $registrationId = DB::table('nadi_registrations')
            ->where('application_id', $applicationId)
            ->value('id');

        $this->actingAs(User::factory()->create([
            'username' => 'laravel-admin-' . Str::random(8),
        ]));

        app(ApprovalWorkflowController::class)->approve($registrationId);

        $control = $this->postJson('/api/v1/nadi/agent/control/poll', [
            'agent_instance_id' => $agentInstanceId,
        ]);

        $control
            ->assertOk()
            ->assertJsonPath('data.agent.installation_state', 'uninstalled')
            ->assertJsonPath('data.applications.0.monitoring_enabled', true);

        $applicationBatch = $this->makeTelemetryBatch(
            $agentInstanceId,
            $applicationId
        );

        $applicationBatch['records'] = [
            $applicationBatch['records'][1],
        ];

        $applicationBatch['records'][0]['record_id'] = (string) Str::uuid();
        $applicationBatch['records'][0]['sequence'] = 1;

        $this->postJson(
            '/api/v1/nadi/agent/telemetry/batches',
            $applicationBatch
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.accepted_count', 1);

        $serverBatch = $this->makeTelemetryBatch(
            $agentInstanceId,
            $applicationId
        );

        $serverBatch['batch_id'] = (string) Str::uuid();
        $serverBatch['records'] = [
            $serverBatch['records'][0],
        ];

        $serverBatch['records'][0]['record_id'] = (string) Str::uuid();
        $serverBatch['records'][0]['sequence'] = 1;

        $this->postJson(
            '/api/v1/nadi/agent/telemetry/batches',
            $serverBatch
        )->assertForbidden();
    }

    public function test_agent_core_can_enroll_without_laravel_applications(): void
    {
        $agentInstanceId = (string) Str::uuid();

        $enrollment = $this->postJson('/api/v1/nadi/agent/enroll', [
            'request_id' => (string) Str::uuid(),
            'server' => [
                'hostname' => 'nadi-core-only-' . Str::uuid(),
                'ip_address' => '127.0.0.1',
                'os_name' => 'Ubuntu',
                'os_version' => '24.04',
                'architecture' => 'x86_64',
            ],
            'agent' => [
                'agent_instance_id' => $agentInstanceId,
                'agent_version' => '1.0.0',
                'protocol_version' => '1.0',
            ],
            'applications' => [],
        ]);

        $enrollment
            ->assertCreated()
            ->assertJsonPath('data.agent_status', 'pending')
            ->assertJsonPath('data.installation_state', 'installed')
            ->assertJsonPath('data.applications', []);
    }

    private function makeTelemetryBatch(
        string $agentInstanceId,
        string $applicationId
    ): array {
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
                    'stream' => 'application_metrics',
                    'sequence' => 1,
                    'observed_at' => $observedAt,
                    'collected_at' => $observedAt,
                    'application_id' => $applicationId,
                    'metric_set' => 'application',
                    'data' => [
                        'health' => [
                            'status' => 'ok',
                        ],
                        'metrics' => [
                            'http_requests_total' => 3,
                        ],
                    ],
                ],
            ],
        ];
    }
}
