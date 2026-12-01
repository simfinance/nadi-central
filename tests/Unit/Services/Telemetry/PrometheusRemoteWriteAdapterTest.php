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
                        'data' => [
                            'cpu' => [
                                'usage_percent' => 12.5,
                            ],
                        ],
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
        $this->assertSame(
            'nadi_server_cpu_usage_percent',
            $request['timeseries'][0]['labels']['__name__']
        );
        $this->assertArrayNotHasKey('user_id', $request['timeseries'][0]['labels']);
        $this->assertArrayNotHasKey('request_id', $request['timeseries'][0]['labels']);
        $this->assertNotSame('', $request['body']);
    }

    public function test_server_disk_network_and_nginx_metrics_are_mapped_from_verified_fields(): void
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
                        'data' => [
                            'disks' => [
                                [
                                    'mount_point' => '/',
                                    'filesystem' => 'ext4',
                                    'usage_percent' => 62.5,
                                    'total_bytes' => 1000,
                                    'used_bytes' => 625,
                                    'available_bytes' => 375,
                                ],
                            ],
                            'network_interfaces' => [
                                [
                                    'interface' => 'eth0',
                                    'receive_bytes' => 100,
                                    'transmit_bytes' => 200,
                                    'receive_packets' => 10,
                                    'transmit_packets' => 20,
                                    'receive_dropped' => 1,
                                    'transmit_dropped' => 2,
                                    'receive_errors' => 3,
                                    'transmit_errors' => 4,
                                ],
                                [
                                    'interface' => 'lo',
                                    'receive_bytes' => 9999,
                                    'transmit_bytes' => 9999,
                                ],
                            ],
                            'nginx' => [
                                'process_status' => 'running',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $names = array_column(
            array_column($request['timeseries'], 'labels'),
            '__name__'
        );

        $this->assertContains('nadi_server_disk_usage_percent', $names);
        $this->assertContains('nadi_server_disk_bytes', $names);
        $this->assertContains('nadi_server_network_bytes_total', $names);
        $this->assertContains('nadi_server_network_packets_total', $names);
        $this->assertContains('nadi_server_network_dropped_total', $names);
        $this->assertContains('nadi_server_network_errors_total', $names);
        $this->assertContains('nadi_server_nginx_process_up', $names);

        foreach ($request['timeseries'] as $timeSeries)
        {
            $this->assertNotSame(
                'lo',
                $timeSeries['labels']['interface'] ?? null
            );
        }
    }

    public function test_application_probe_metrics_use_fixed_probe_allowlist(): void
    {
        $adapter = new PrometheusRemoteWriteAdapter();
        $request = $adapter->buildWriteRequest([
            'server_id' => 'server-123',
            'agent_id' => 'agent-123',
            'records' => [
                [
                    'stream' => 'application_metrics',
                    'application_id' => 'application-123',
                    'observed_at' => '2026-11-30T00:00:00Z',
                    'data' => [
                        'data' => [
                            'health' => [
                                'status' => 'healthy',
                                'latency_ms' => 12,
                            ],
                            'database' => [
                                'status' => 'failed',
                                'latency_ms' => 4,
                            ],
                            'untrusted_probe' => [
                                'status' => 'healthy',
                                'latency_ms' => 1,
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $names = array_column(
            array_column($request['timeseries'], 'labels'),
            '__name__'
        );

        $this->assertContains('nadi_application_probe_up', $names);
        $this->assertContains(
            'nadi_application_probe_latency_milliseconds',
            $names
        );

        foreach ($request['timeseries'] as $timeSeries)
        {
            $this->assertNotSame(
                'untrusted_probe',
                $timeSeries['labels']['probe'] ?? null
            );
        }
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

    public function test_unknown_metric_payload_is_not_treated_as_delivered(): void
    {
        $adapter = new PrometheusRemoteWriteAdapter();

        $result = $adapter->deliver([
            'server_id' => 'server-123',
            'agent_id' => 'agent-123',
            'records' => [
                [
                    'stream' => 'server_metrics',
                    'observed_at' => '2026-11-30T00:00:00Z',
                    'data' => [
                        'data' => [
                            'unverified_metric_field' => 10,
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertFalse($result->accepted);
        $this->assertFalse($result->retryable);
        $this->assertSame(
            'prometheus_no_mapped_samples',
            $result->errorCode
        );
    }

    public function test_unimplemented_queue_jobs_stream_is_not_exported(): void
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

    public function test_queue_and_scheduler_metrics_use_fixed_field_allowlists(): void
    {
        $adapter = new PrometheusRemoteWriteAdapter();
        $request = $adapter->buildWriteRequest([
            'server_id' => 'server-123',
            'agent_id' => 'agent-123',
            'records' => [
                [
                    'stream' => 'queue_metrics',
                    'application_id' => 'application-123',
                    'observed_at' => '2026-11-30T00:00:00Z',
                    'data' => [
                        'data' => [
                            'status' => 'ok',
                            'pending_jobs' => 7,
                            'jobs_processed_total' => 120,
                            'jobs_failed_total' => 3,
                            'untrusted_field' => 'must-not-be-exported',
                        ],
                    ],
                ],
                [
                    'stream' => 'scheduler_metrics',
                    'application_id' => 'application-123',
                    'observed_at' => '2026-11-30T00:00:01Z',
                    'data' => [
                        'data' => [
                            'status' => 'ok',
                            'tasks_finished_total' => 42,
                            'tasks_failed_total' => 2,
                            'untrusted_field' => 'must-not-be-exported',
                        ],
                    ],
                ],
            ],
        ]);

        $samples = [];

        foreach ($request['timeseries'] as $timeSeries)
        {
            $samples[$timeSeries['labels']['__name__']] = [
                'labels' => $timeSeries['labels'],
                'sample' => $timeSeries['samples'][0],
            ];
        }

        $this->assertSame(
            7.0,
            $samples['nadi_application_queue_pending_jobs']['sample']['value']
        );
        $this->assertSame(
            120.0,
            $samples['nadi_application_queue_jobs_processed_total']['sample']['value']
        );
        $this->assertSame(
            3.0,
            $samples['nadi_application_queue_jobs_failed_total']['sample']['value']
        );
        $this->assertSame(
            42.0,
            $samples['nadi_application_scheduler_tasks_finished_total']['sample']['value']
        );
        $this->assertSame(
            2.0,
            $samples['nadi_application_scheduler_tasks_failed_total']['sample']['value']
        );
        $this->assertSame(
            1.0,
            $samples['nadi_application_scheduler_heartbeat_observed']['sample']['value']
        );

        foreach ($request['timeseries'] as $timeSeries)
        {
            $this->assertSame(
                'application-123',
                $timeSeries['labels']['application_id']
            );
            $this->assertArrayNotHasKey(
                'untrusted_field',
                $timeSeries['labels']
            );
        }

        $this->assertCount(6, $request['timeseries']);
    }

    public function test_database_probe_state_maps_all_five_baseline_metrics(): void
    {
        $adapter = new PrometheusRemoteWriteAdapter();
        $observedAt = '2026-11-30T01:23:45.678901+00:00';

        $request = $adapter->buildWriteRequest([
            'server_id' => 'server-123',
            'agent_id' => 'agent-123',
            'records' => [
                [
                    'stream' => 'database_metrics',
                    'application_id' => 'application-123',
                    'observed_at' => '2026-11-30T01:23:45.678901Z',
                    'data' => [
                        'status' => 'failed',
                        'driver' => null,
                        'latency_ms' => 25.5,
                        'checked_at' => $observedAt,
                        'cache_hit' => false,
                        'error_code' => 'connection_timeout',
                    ],
                    'central_probe_state' => [
                        'status' => 'failed',
                        'latency_ms' => 25.5,
                        'last_success_at' => '2026-11-30T01:20:00.000000+00:00',
                        'failures_total' => 7,
                        'observed_at' => $observedAt,
                    ],
                ],
            ],
        ]);

        $samples = [];

        foreach ($request['timeseries'] as $series)
        {
            $samples[$series['labels']['__name__']] = $series['samples'][0];
            $this->assertSame(
                'application-123',
                $series['labels']['application_id']
            );
        }

        $expectedNames = [
            'laravel_db_connection_status',
            'laravel_db_connection_duration_seconds',
            'laravel_db_last_success_timestamp',
            'laravel_db_probe_failures_total',
            'laravel_db_query_success',
        ];

        $this->assertEqualsCanonicalizing(
            $expectedNames,
            array_keys($samples)
        );

        $this->assertSame(0.0, $samples['laravel_db_connection_status']['value']);
        $this->assertSame(0.0255, $samples['laravel_db_connection_duration_seconds']['value']);
        $this->assertSame(7.0, $samples['laravel_db_probe_failures_total']['value']);
        $this->assertSame(0.0, $samples['laravel_db_query_success']['value']);
        $this->assertGreaterThan(
            0,
            $samples['laravel_db_last_success_timestamp']['value']
        );

        foreach ($samples as $sample)
        {
            $this->assertSame(
                1796001825678,
                $sample['timestamp']
            );
        }
    }

    public function test_database_last_success_metric_is_omitted_before_first_success(): void
    {
        $adapter = new PrometheusRemoteWriteAdapter();

        $request = $adapter->buildWriteRequest([
            'server_id' => 'server-123',
            'agent_id' => 'agent-123',
            'records' => [
                [
                    'stream' => 'database_metrics',
                    'application_id' => 'application-123',
                    'observed_at' => '2026-11-30T01:23:45Z',
                    'data' => [
                        'status' => 'failed',
                        'latency_ms' => 10,
                    ],
                    'central_probe_state' => [
                        'status' => 'failed',
                        'latency_ms' => 10,
                        'last_success_at' => null,
                        'failures_total' => 1,
                        'observed_at' => '2026-11-30T01:23:45+00:00',
                    ],
                ],
            ],
        ]);

        $names = array_column(
            array_column($request['timeseries'], 'labels'),
            '__name__'
        );

        $this->assertNotContains(
            'laravel_db_last_success_timestamp',
            $names
        );
    }
}
