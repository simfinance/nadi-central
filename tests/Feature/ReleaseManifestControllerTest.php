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
    public function test_release_manifest_does_not_publish_unsigned_placeholder_bootstrap_digests(): void
    {
        config([
            'nadi.release_manifest.enabled' => true,
        ]);

        $response = $this->get('/api/v1/nadi/releases/manifest');

        $response->assertStatus(503);
    }

}
