<?php

namespace Tests\Feature;

use App\Models\NadiAgent;
use App\Models\NadiApplication;
use App\Models\NadiServer;
use App\Services\Telemetry\TelemetryAuthorizationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TelemetryAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_application_telemetry_does_not_require_agent_core_approval(): void
    {
        $identity = $this->createIdentity('approved');

        $identity['agent']->status = 'pending';
        $identity['agent']->save();

        $authorized = app(TelemetryAuthorizationService::class)
            ->authorizeAndSanitize(
                $this->payload('application_metrics', $identity['application']->id),
                $identity['agent']
            );

        $this->assertSame(
            'application_metrics',
            $authorized['records'][0]['stream']
        );
    }

    public function test_nginx_vhost_stream_is_rejected_until_a_collector_is_available(): void
    {
        $identity = $this->createIdentity('approved');

        $this->assertAuthorizationRejected(
            $this->payload('nginx_vhost_metrics'),
            $identity['agent'],
            422
        );
    }

    public function test_application_telemetry_is_rejected_while_registration_is_pending(): void
    {
        $identity = $this->createIdentity('pending');
        $identity['agent']->status = 'approved';
        $identity['agent']->save();

        $this->assertAuthorizationRejected(
            $this->payload('application_metrics', $identity['application']->id),
            $identity['agent'],
            403
        );
    }

    public function test_suspended_agent_core_does_not_block_approved_application_telemetry(): void
    {
        $identity = $this->createIdentity('approved');
        $identity['agent']->status = 'suspended';
        $identity['agent']->save();

        $authorized = app(TelemetryAuthorizationService::class)
            ->authorizeAndSanitize(
                $this->payload('application_metrics', $identity['application']->id),
                $identity['agent']
            );

        $this->assertSame(
            'application_metrics',
            $authorized['records'][0]['stream']
        );
    }

    public function test_application_telemetry_does_not_require_agent_core_to_be_installed(): void
    {
        $identity = $this->createIdentity('approved');
        $identity['agent']->installation_state = 'uninstalled';
        $identity['agent']->save();

        $authorized = app(TelemetryAuthorizationService::class)
            ->authorizeAndSanitize(
                $this->payload('application_metrics', $identity['application']->id),
                $identity['agent']
            );

        $this->assertSame(
            'application_metrics',
            $authorized['records'][0]['stream']
        );
    }

    public function test_approved_application_can_send_application_metrics_without_activation_grant(): void
    {
        $identity = $this->createIdentity('approved');

        $authorized = app(TelemetryAuthorizationService::class)
            ->authorizeAndSanitize(
                $this->payload('application_metrics', $identity['application']->id),
                $identity['agent']
            );

        $this->assertSame(
            'application_metrics',
            $authorized['records'][0]['stream']
        );
    }

    public function test_application_telemetry_cannot_cross_agent_boundary(): void
    {
        $identity = $this->createIdentity('approved');
        $foreignIdentity = $this->createIdentity('approved');

        $this->assertAuthorizationRejected(
            $this->payload('application_metrics', $foreignIdentity['application']->id),
            $identity['agent'],
            403
        );
    }

    public function test_suspending_application_stops_telemetry(): void
    {
        $identity = $this->createIdentity('approved');
        $identity['application']->monitoring_suspended_at = now('UTC');
        $identity['application']->save();

        $this->assertAuthorizationRejected(
            $this->payload('application_metrics', $identity['application']->id),
            $identity['agent'],
            403
        );
    }

    public function test_server_metrics_require_agent_approval_but_not_application_approval(): void
    {
        $identity = $this->createIdentity('pending');

        $this->assertAuthorizationRejected(
            $this->payload('server_metrics'),
            $identity['agent'],
            403
        );

        $identity['agent']->status = 'approved';
        $identity['agent']->save();

        $authorized = app(TelemetryAuthorizationService::class)
            ->authorizeAndSanitize(
                $this->payload('server_metrics'),
                $identity['agent']
            );

        $this->assertSame(
            'server_metrics',
            $authorized['records'][0]['stream']
        );

        $this->assertSame(
            'pending',
            $identity['application']->registration_status
        );
    }

    private function assertAuthorizationRejected(
        array $payload,
        NadiAgent $agent,
        int $expectedStatus
    ): void
    {
        try
        {
            app(TelemetryAuthorizationService::class)
                ->authorizeAndSanitize($payload, $agent);

            $this->fail('Telemetry authorization should have been rejected.');
        }
        catch (HttpException $exception)
        {
            $this->assertSame($expectedStatus, $exception->getStatusCode());
        }
    }

    private function payload(
        string $stream,
        ?string $applicationId = null
    ): array
    {
        $record = [
            'record_id' => (string) Str::uuid(),
            'stream' => $stream,
            'sequence' => 1,
            'observed_at' => now('UTC')->toISOString(),
            'collected_at' => now('UTC')->toISOString(),
            'metric_set' => 'test',
            'data' => [
                'value' => 1,
            ],
        ];

        if ($applicationId !== null)
        {
            $record['application_id'] = $applicationId;
        }

        return [
            'records' => [
                $record,
            ],
        ];
    }

    private function createIdentity(string $status): array
    {
        $server = NadiServer::create([
            'hostname' => 'nadi-test-' . Str::uuid(),
            'ip_address' => '127.0.0.1',
            'os_name' => 'Ubuntu',
            'os_version' => '26.04',
            'architecture' => 'x86_64',
            'status' => 'registered',
        ]);

        $agent = NadiAgent::create([
            'server_id' => $server->id,
            'agent_instance_id' => (string) Str::uuid(),
            'agent_version' => '1.0.0',
            'protocol_version' => '1',
            'installation_state' => 'installed',
            'status' => $status === 'approved' ? 'approved' : 'pending',
        ]);

        $approved = $status === 'approved';

        $application = NadiApplication::create([
            'agent_id' => $agent->id,
            'application_name' => 'NADI Test Application',
            'application_key' => (string) Str::uuid(),
            'environment' => 'testing',
            'framework' => 'laravel',
            'framework_version' => '13',
            'php_version' => PHP_VERSION,
            'registration_status' => $approved ? 'approved' : 'pending',
            'activation_status' => $approved ? 'active' : 'pending',
            'monitoring_status' => $approved ? 'active' : 'dormant',
        ]);

        return [
            'server' => $server,
            'agent' => $agent,
            'application' => $application,
        ];
    }
}
