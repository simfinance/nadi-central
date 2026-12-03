<?php

namespace Tests\Feature;

use App\Http\Controllers\TelemetryController;
use App\Models\NadiAgent;
use App\Models\NadiApplication;
use App\Models\NadiServer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tests\TestCase;

class TelemetryApplicationDedicatedStreamsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_application_dashboard_reads_queue_and_scheduler_from_dedicated_streams(): void
    {
        $server = NadiServer::create([
            'hostname' => 'nadi-dedicated-stream-test-' . Str::uuid(),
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
            'status' => 'registered',
        ]);

        $application = NadiApplication::create([
            'agent_id' => $agent->id,
            'application_name' => 'Dedicated Stream Test',
            'application_key' => (string) Str::uuid(),
            'environment' => 'testing',
            'framework' => 'laravel',
            'framework_version' => '13',
            'php_version' => PHP_VERSION,
            'registration_status' => 'approved',
            'activation_status' => 'active',
            'monitoring_status' => 'active',
        ]);

        $now = CarbonImmutable::now('UTC');
        $batchId = (string) Str::uuid();

        DB::table('nadi_telemetry_batches')->insert([
            'id' => $batchId,
            'agent_id' => $agent->id,
            'batch_id' => (string) Str::uuid(),
            'protocol_version' => '1.0',
            'payload_hash' => hash('sha256', 'dedicated-stream-test'),
            'sent_at' => $now->format('Y-m-d H:i:s.u'),
            'received_at' => $now->format('Y-m-d H:i:s.u'),
            'batch_status' => 'accepted',
            'record_count' => 4,
            'accepted_count' => 4,
            'duplicate_count' => 0,
            'rejected_count' => 0,
            'created_at' => $now->format('Y-m-d H:i:s.u'),
        ]);

        $streams = [];

        foreach ([
            'application_metrics',
            'database_metrics',
            'queue_metrics',
            'scheduler_metrics',
        ] as $streamName)
        {
            $streamId = (string) Str::uuid();
            $streams[$streamName] = $streamId;

            DB::table('nadi_telemetry_streams')->insert([
                'id' => $streamId,
                'agent_id' => $agent->id,
                'application_id' => $application->id,
                'stream_key' => hash('sha256', $application->id . '|' . $streamName),
                'stream_name' => $streamName,
                'source' => 'laravel',
                'last_contiguous_sequence' => 1,
                'max_sequence_seen' => 1,
                'last_observed_at' => $now->format('Y-m-d H:i:s.u'),
                'last_received_at' => $now->format('Y-m-d H:i:s.u'),
                'created_at' => $now->format('Y-m-d H:i:s.u'),
                'updated_at' => $now->format('Y-m-d H:i:s.u'),
            ]);
        }

        foreach ([
            'database_metrics' => [
                'status' => 'failed',
                'error_code' => 'database_connection_failed',
            ],
            'queue_metrics' => [
                'status' => 'available',
                'workers' => [
                    'running' => 2,
                ],
            ],
            'scheduler_metrics' => [
                'status' => 'degraded',
                'last_run' => [
                    'status' => 'failed',
                    'exit_code' => 1,
                ],
            ],
        ] as $streamName => $data)
        {
            DB::table('nadi_telemetry_records')->insert([
                'id' => (string) Str::uuid(),
                'batch_id' => $batchId,
                'stream_id' => $streams[$streamName],
                'agent_id' => $agent->id,
                'application_id' => $application->id,
                'record_id' => (string) Str::uuid(),
                'sequence' => 1,
                'observed_at' => $now->format('Y-m-d H:i:s.u'),
                'collected_at' => $now->format('Y-m-d H:i:s.u'),
                'data' => json_encode([
                    'metric_set' => null,
                    'data' => $data,
                ], JSON_THROW_ON_ERROR),
                'created_at' => $now->format('Y-m-d H:i:s.u'),
            ]);
        }

        DB::table('nadi_telemetry_records')->insert([
            'id' => (string) Str::uuid(),
            'batch_id' => $batchId,
            'stream_id' => $streams['queue_metrics'],
            'agent_id' => $agent->id,
            'application_id' => $application->id,
            'record_id' => (string) Str::uuid(),
            'sequence' => 2,
            'observed_at' => $now->subMinute()->format('Y-m-d H:i:s.u'),
            'collected_at' => $now->subMinute()->format('Y-m-d H:i:s.u'),
            'data' => json_encode([
                'metric_set' => null,
                'data' => [
                    'status' => 'unknown',
                    'workers' => [
                        'running' => 0,
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
            'created_at' => $now->format('Y-m-d H:i:s.u'),
        ]);

        $applicationStream = (object) [
            'id' => $streams['application_metrics'],
            'application_id' => $application->id,
            'application_name' => $application->application_name,
            'application_key' => $application->application_key,
            'environment' => $application->environment,
            'framework' => $application->framework,
            'monitoring_status' => $application->monitoring_status,
            'activation_status' => $application->activation_status,
        ];

        $method = new ReflectionMethod(
            TelemetryController::class,
            'applicationSection'
        );

        $result = $method->invoke(
            new TelemetryController(),
            $applicationStream,
            $now->subHour(),
            $now->addMinute(),
            60
        );

        $this->assertSame(
            'failed',
            $result['probes']['database']['status']
        );

        $this->assertSame(
            0.0,
            $result['probes']['database']['availability']
        );

        $this->assertSame(
            'available',
            $result['probes']['queue']['status']
        );

        $this->assertSame(
            100.0,
            $result['probes']['queue']['availability']
        );

        $this->assertSame(
            'degraded',
            $result['probes']['scheduler']['status']
        );

        $this->assertSame(
            0.0,
            $result['probes']['scheduler']['availability']
        );
    }
}
