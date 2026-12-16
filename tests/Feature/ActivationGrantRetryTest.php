<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Nadi\AgentControlController;
use App\Models\NadiAgent;
use App\Models\NadiApplication;
use App\Models\NadiApplicationEndpoint;
use App\Models\NadiServer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

class ActivationGrantRetryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_control_poll_activates_telemetry_after_admin_approval_without_a_grant(): void
    {
        $identity = $this->createIdentity('approved', 'active', 'active');

        $request = Request::create('/api/v1/nadi/agent/control/poll', 'POST', [
            'agent_instance_id' => $identity['agent']->agent_instance_id,
        ]);

        $response = app(AgentControlController::class)->poll($request);
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($payload['success']);
        $this->assertTrue($payload['data']['applications'][0]['monitoring_enabled']);
        $this->assertNull($payload['data']['applications'][0]['activation_grant']);
    }

    public function test_control_poll_keeps_unapproved_application_dormant(): void
    {
        $identity = $this->createIdentity('pending', 'pending', 'dormant');

        $request = Request::create('/api/v1/nadi/agent/control/poll', 'POST', [
            'agent_instance_id' => $identity['agent']->agent_instance_id,
        ]);

        $response = app(AgentControlController::class)->poll($request);
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertFalse($payload['data']['applications'][0]['monitoring_enabled']);
        $this->assertNull($payload['data']['applications'][0]['activation_grant']);
    }

    private function createIdentity(
        string $registrationStatus,
        string $activationStatus,
        string $monitoringStatus
    ): array {
        $server = NadiServer::create([
            'hostname' => 'nadi-control-test-' . Str::uuid(),
            'ip_address' => '127.0.0.1',
            'os_name' => 'Ubuntu',
            'os_version' => '26.04',
            'architecture' => 'x86_64',
            'status' => 'registered',
        ]);

        $agent = NadiAgent::create([
            'server_id' => $server->id,
            'agent_instance_id' => (string) Str::uuid(),
            'agent_version' => '0.7.6',
            'protocol_version' => '1',
            'installation_state' => 'installed',
            'status' => 'registered',
        ]);

        $application = NadiApplication::create([
            'agent_id' => $agent->id,
            'application_name' => 'NADI Control Test Application',
            'application_key' => (string) Str::uuid(),
            'environment' => 'testing',
            'framework' => 'laravel',
            'framework_version' => '13',
            'php_version' => PHP_VERSION,
            'registration_status' => $registrationStatus,
            'activation_status' => $activationStatus,
            'monitoring_status' => $monitoringStatus,
        ]);

        NadiApplicationEndpoint::create([
            'application_id' => $application->id,
            'base_url' => 'https://test.example.invalid',
            'endpoint_prefix' => '/_nadi/v1',
            'verification_status' => 'pending',
        ]);

        return [
            'server' => $server,
            'agent' => $agent,
            'application' => $application,
        ];
    }
}
