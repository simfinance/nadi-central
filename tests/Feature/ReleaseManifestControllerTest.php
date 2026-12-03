<?php

namespace Tests\Feature;

use Tests\TestCase;

class ReleaseManifestControllerTest extends TestCase
{
    public function test_release_manifest_is_disabled_by_default(): void
    {
        config([
            'nadi.release_manifest.enabled' => false,
        ]);

        $response = $this->getJson('/api/v1/nadi/releases/manifest');

        $response
            ->assertStatus(503)
            ->assertJson([
                'success' => false,
                'message' => 'Agent release distribution is disabled until the release assets are published and verified.',
            ])
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
    public function test_release_manifest_fails_closed_when_host_bootstrap_digests_are_unpublished(): void
    {
        config([
            'nadi.release_manifest.enabled' => true,
        ]);

        $response = $this->get('/api/v1/nadi/releases/manifest');

        $response
            ->assertStatus(503)
            ->assertJson([
                'success' => false,
                'message' => 'Release manifest is temporarily unavailable.',
            ])
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        self::assertStringContainsString(
            'no-store',
            (string) $response->headers->get('Cache-Control')
        );
    }

}
