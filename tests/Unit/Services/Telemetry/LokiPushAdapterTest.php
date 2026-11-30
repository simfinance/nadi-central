<?php

namespace Tests\Unit\Services\Telemetry;

use App\Services\Telemetry\LokiPushAdapter;
use Tests\TestCase;

class LokiPushAdapterTest extends TestCase
{
    public function test_log_entries_use_only_stable_allowlisted_labels(): void
    {
        config([
            'nadi.telemetry.logs_enabled' => true,
        ]);

        $entries = (new LokiPushAdapter())->buildEntries([
            'server_id' => 'server-123',
            'records' => [
                [
                    'stream' => 'application_logs',
                    'application_id' => 'application-123',
                    'observed_at' => '2026-11-30T00:00:00Z',
                    'data' => [
                        'timestamp' => '2026-11-30T00:00:00Z',
                        'level' => 'error',
                        'channel' => 'security-channel',
                        'message' => 'Authorization: Bearer abc123',
                        'context' => [
                            'access_token' => 'secret',
                            'count' => 2,
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertCount(1, $entries);
        $this->assertArrayHasKey('stream', $entries[0]);
        $this->assertArrayNotHasKey('channel', $entries[0]['stream']);
        $this->assertArrayHasKey('application_id', $entries[0]['stream']);

        $line = json_decode(
            $entries[0]['values'][0][1],
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertStringNotContainsString('abc123', $line['message']);
        $this->assertArrayNotHasKey('channel', $line);

        $metadata = $entries[0]['values'][0][2] ?? [];

        $this->assertArrayNotHasKey('access_token', $metadata);
        $this->assertSame('2', $metadata['count']);
    }

    public function test_unsupported_log_stream_is_not_forwarded(): void
    {
        config([
            'nadi.telemetry.logs_enabled' => true,
        ]);

        $entries = (new LokiPushAdapter())->buildEntries([
            'server_id' => 'server-123',
            'records' => [
                [
                    'stream' => 'nginx_access_logs',
                    'observed_at' => '2026-11-30T00:00:00Z',
                    'data' => [
                        'message' => 'must not be forwarded',
                    ],
                ],
            ],
        ]);

        $this->assertSame([], $entries);
    }

    public function test_delivery_without_supported_entries_is_not_acknowledged(): void
    {
        config([
            'nadi.telemetry.logs_enabled' => true,
        ]);

        $result = (new LokiPushAdapter())->deliver([
            'server_id' => 'server-123',
            'records' => [
                [
                    'stream' => 'nginx_access_logs',
                    'observed_at' => '2026-11-30T00:00:00Z',
                    'data' => [
                        'message' => 'unsupported stream',
                    ],
                ],
            ],
        ]);

        $this->assertFalse($result->accepted);
        $this->assertFalse($result->retryable);
        $this->assertSame(
            'loki_no_supported_entries',
            $result->errorCode
        );
    }

    public function test_logs_remain_disabled_by_default(): void
    {
        config([
            'nadi.telemetry.logs_enabled' => false,
        ]);

        $entries = (new LokiPushAdapter())->buildEntries([
            'server_id' => 'server-123',
            'records' => [
                [
                    'stream' => 'application_logs',
                    'application_id' => 'application-123',
                    'observed_at' => '2026-11-30T00:00:00Z',
                    'data' => [
                        'timestamp' => '2026-11-30T00:00:00Z',
                        'level' => 'error',
                        'channel' => 'application',
                        'message' => 'example',
                    ],
                ],
            ],
        ]);

        $this->assertSame([], $entries);
    }
}
