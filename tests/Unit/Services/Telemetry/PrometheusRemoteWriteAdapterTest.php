<?php

namespace Tests\Unit\Services\Telemetry;

use App\Services\Telemetry\PrometheusRemoteWriteAdapter;
use PHPUnit\Framework\TestCase;

class PrometheusRemoteWriteAdapterTest extends TestCase
{
    public function test_remote_write_preserves_timestamp_and_uses_only_safe_labels(): void
    {
        $adapter = new PrometheusRemoteWriteAdapter();
        $timestamp = '2026-11-30T01:23:45.678901Z';

        $request = $adapter->buildWriteRequest([
            'server_id' => 'server-123',
            'agent_id' => 'agent-123',
            'records' => [
                [
                    'stream' => 'server_metrics',
                    'observed_at' => $timestamp,
                    'application_id' => null,
                    'data' => [
                        'cpu_percent' => 12.5,
                        'user_id' => 999,
                        'request_id' => 'high-cardinality',
                    ],
                ],
            ],
        ]);

        $sample = $request['timeseries'][0]['samples'][0];

        $this->assertSame(
            1796001825678,
            $sample['timestamp']
        );
        $this->assertArrayNotHasKey('user_id', $request['timeseries'][0]['labels']);
        $this->assertArrayNotHasKey('request_id', $request['timeseries'][0]['labels']);
        $this->assertNotSame('', $request['body']);
    }

    public function test_unknown_metric_fields_are_not_exported(): void
    {
        $adapter = new PrometheusRemoteWriteAdapter();
        $request = $adapter->buildWriteRequest([
            'server_id' => 'server-123',
            'agent_id' => 'agent-123',
            'records' => [
                [
                    'stream' => 'server_metrics',
                    'observed_at' => '2026-11-30T00:00:00Z',
                    'data' => [
                        'arbitrary_sensitive_payload' => 'secret',
                    ],
                ],
            ],
        ]);

        $this->assertSame([], $request['timeseries']);
    }

    public function test_streams_without_verified_field_mapping_produce_no_samples(): void
    {
        $adapter = new PrometheusRemoteWriteAdapter();
        $request = $adapter->buildWriteRequest([
            'server_id' => 'server-123',
            'agent_id' => 'agent-123',
            'records' => [
                [
                    'stream' => 'queue_jobs',
                    'observed_at' => '2026-11-30T00:00:00Z',
                    'data' => [
                        'pending' => 100,
                    ],
                ],
            ],
        ]);

        $this->assertSame([], $request['timeseries']);
    }
}
