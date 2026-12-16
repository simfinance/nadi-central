<?php

namespace Tests\Feature;

use Tests\TestCase;

class ReleaseManifestControllerTest extends TestCase
{
    public function test_release_manifest_returns_agent_download_urls_without_signatures_or_checksums(): void
    {
        $response = $this->getJson('/api/v1/nadi/releases/manifest');

        $response
            ->assertOk()
            ->assertJsonPath('schema_version', 1)
            ->assertJsonPath('product', 'nadi-agent')
            ->assertJsonPath('artifacts.0.os', 'linux')
            ->assertJsonPath('artifacts.0.architecture', 'amd64')
            ->assertJsonPath(
                'artifacts.0.url',
                'https://github.com/simfinance/nadi-agent/releases/download/v0.7.6-rc.3/nadi-agent-linux-amd64'
            )
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'public, max-age=300');

        self::assertArrayNotHasKey('sha256', $response->json('artifacts.0'));
        self::assertArrayNotHasKey('key_id', $response->json());
        self::assertNull($response->headers->get('X-NADI-Manifest-Signature'));
    }
}
