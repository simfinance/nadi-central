<?php

namespace Tests\Unit\Services\Telemetry;

use App\Services\Telemetry\LokiPushAdapter;
use PHPUnit\Framework\TestCase;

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
                        'environment' => 'production',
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
        $this->assertStringNotContainsString('abc123', $entries[0]['values'][0][1]);
        $this->assertStringNotContainsString('secret', $entries[0]['values'][0][1]);
    }
}
