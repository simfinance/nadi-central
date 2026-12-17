<?php

namespace Tests\Integration;

use App\Services\Telemetry\LokiPushAdapter;
use App\Services\Telemetry\PrometheusRemoteWriteAdapter;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelemetryBackendIntegrationTest extends TestCase
{
    public function test_prometheus_remote_write_v1_is_accepted_and_queryable(): void
    {
        config([
            'nadi.telemetry_outbox.prometheus.url' => 'http://127.0.0.1:9090',
            'nadi.telemetry_outbox.prometheus.token' => '',
            'nadi.telemetry_outbox.http_timeout_seconds' => 10,
            'nadi.telemetry_outbox.connect_timeout_seconds' => 3,
        ]);

        $serverId = 'server-' . bin2hex(random_bytes(8));
        $agentId = 'agent-' . bin2hex(random_bytes(8));
        $observedAt = now('UTC')->subSeconds(2)->format('Y-m-d\TH:i:s.u\Z');

        $result = app(PrometheusRemoteWriteAdapter::class)->deliver([
            'protocol_version' => 1,
            'batch_id' => 'batch-' . bin2hex(random_bytes(8)),
            'server_id' => $serverId,
            'agent_id' => $agentId,
            'records' => [
                [
                    'stream' => 'server_metrics',
                    'observed_at' => $observedAt,
                    'application_id' => null,
                    'data' => [
                        'data' => [
                            'cpu' => [
                                'usage_percent' => 42.5,
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertTrue(
            $result->accepted,
            'Prometheus Remote Write failed: ' . $result->errorCode
        );

        $query = sprintf(
            'nadi_server_cpu_usage_percent{server_id="%s",agent_id="%s"}',
            $serverId,
            $agentId
        );

        $observedDate = new \DateTimeImmutable($observedAt);
        $expectedTimestampMilliseconds = ((int) $observedDate->format('U') * 1000)
            + (int) floor((int) $observedDate->format('u') / 1000);

        $response = Http::timeout(5)->get(
            'http://127.0.0.1:9090/api/v1/query',
            [
                'query' => $query,
            ]
        );

        $this->assertTrue($response->successful());
        $series = $response->json('data.result', []);

        $this->assertNotEmpty(
            $series,
            'Prometheus accepted Remote Write but did not return the sample.'
        );

        $sample = $series[0]['value'] ?? [];

        $this->assertNotEmpty($sample);
        $this->assertEquals(42.5, (float) $sample[1]);

        $timestampResponse = Http::timeout(5)->get(
            'http://127.0.0.1:9090/api/v1/query',
            [
                'query' => sprintf('timestamp(%s)', $query),
            ]
        );

        $this->assertTrue($timestampResponse->successful());

        $timestampSample = $timestampResponse->json('data.result.0.value', []);

        $this->assertNotEmpty($timestampSample);
        $this->assertEqualsWithDelta(
            $expectedTimestampMilliseconds / 1000,
            (float) $timestampSample[1],
            0.001,
            'Prometheus Remote Write must preserve the source timestamp to milliseconds.'
        );
    }

    public function test_loki_push_api_is_accepted_and_queryable(): void
    {
        config([
            'nadi.telemetry.logs_enabled' => true,
            'nadi.telemetry_outbox.loki.url' => 'http://127.0.0.1:3100',
            'nadi.telemetry_outbox.loki.token' => '',
            'nadi.telemetry_outbox.loki.tenant_id' => '',
            'nadi.telemetry_outbox.http_timeout_seconds' => 10,
            'nadi.telemetry_outbox.connect_timeout_seconds' => 3,
        ]);

        $serverId = 'server-' . bin2hex(random_bytes(8));
        $applicationId = 'application-' . bin2hex(random_bytes(8));
        $message = 'nadi-loki-integration-' . bin2hex(random_bytes(8));
        $eventMessage = 'nadi-application-event-' . bin2hex(random_bytes(8));
        $observedAt = now('UTC')->subSeconds(2)->toIso8601String();

        $result = app(LokiPushAdapter::class)->deliver([
            'protocol_version' => 1,
            'batch_id' => 'batch-' . bin2hex(random_bytes(8)),
            'server_id' => $serverId,
            'agent_id' => 'agent-' . bin2hex(random_bytes(8)),
            'records' => [
                [
                    'stream' => 'application_events',
                    'application_id' => $applicationId,
                    'observed_at' => $observedAt,
                    'data' => [
                        'timestamp' => $observedAt,
                        'level' => 'error',
                        'channel' => 'laravel_application_events',
                        'message' => $eventMessage,
                        'context' => [
                            'event_type' => 'application_exception',
                        ],
                    ],
                ],
                [
                    'stream' => 'application_logs',
                    'application_id' => $applicationId,
                    'observed_at' => $observedAt,
                    'data' => [
                        'timestamp' => $observedAt,
                        'level' => 'info',
                        'channel' => 'integration',
                        'message' => $message,
                        'context' => [
                            'test_run' => 'telemetry-backend-integration',
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertTrue(
            $result->accepted,
            'Loki Push API failed: ' . $result->errorCode
        );

        $query = sprintf(
            '{server_id="%s",application_id="%s",stream="application_logs"}',
            $serverId,
            $applicationId
        );

        $response = Http::timeout(5)->get(
            'http://127.0.0.1:3100/loki/api/v1/query_range',
            [
                'query' => $query,
                'start' => (string) (now('UTC')->subMinutes(5)->timestamp * 1000000000),
                'end' => (string) (now('UTC')->addMinutes(1)->timestamp * 1000000000),
                'limit' => 20,
                'direction' => 'backward',
            ]
        );

        $this->assertTrue($response->successful());
        $streams = $response->json('data.result', []);
        $lines = [];

        foreach ($streams as $stream)
        {
            foreach (($stream['values'] ?? []) as $value)
            {
                $lines[] = (string) ($value[1] ?? '');
            }
        }

        $this->assertNotEmpty(
            $lines,
            'Loki accepted Push but query_range returned no log entries.'
        );

        $returnedTimestamps = [];

        foreach ($streams as $stream)
        {
            foreach (($stream['values'] ?? []) as $value)
            {
                $returnedTimestamps[] = (string) ($value[0] ?? '');
            }
        }

        $observedDate = new \DateTimeImmutable($observedAt);
        $expectedNanoseconds = (string) (
            ((int) $observedDate->format('U') * 1000000000)
            + ((int) $observedDate->format('u') * 1000)
        );

        $this->assertContains(
            $expectedNanoseconds,
            $returnedTimestamps,
            'Loki Push must preserve the source timestamp to nanoseconds.'
        );

        $this->assertStringContainsString(
            $message,
            implode("\n", $lines)
        );

        $eventQuery = sprintf(
            '{server_id="%s",application_id="%s",stream="application_events"}',
            $serverId,
            $applicationId
        );
        $eventResponse = Http::timeout(5)->get(
            'http://127.0.0.1:3100/loki/api/v1/query_range',
            [
                'query' => $eventQuery,
                'start' => (string) (now('UTC')->subMinutes(5)->timestamp * 1000000000),
                'end' => (string) (now('UTC')->addMinutes(1)->timestamp * 1000000000),
                'limit' => 20,
                'direction' => 'backward',
            ]
        );
        $this->assertTrue($eventResponse->successful());
        $eventLines = collect($eventResponse->json('data.result', []))
            ->flatMap(fn (array $stream): array => collect($stream['values'] ?? [])
                ->map(fn (array $value): string => (string) ($value[1] ?? ''))->all())
            ->all();
        $this->assertStringContainsString($eventMessage, implode("\n", $eventLines));
    }
}
