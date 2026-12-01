<?php

namespace Tests\Unit\Services\Release;

use App\Services\Release\ReleaseManifestKeyVerifier;
use PHPUnit\Framework\TestCase;

class ReleaseManifestKeyVerifierTest extends TestCase
{
    private const TEST_PUBLIC_KEY_PEM = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MCowBQYDK2VwAyEA11qYAYKxCrfVS/7TyWQHOg7hcvPapiMlrwIaaPcHURo=
-----END PUBLIC KEY-----
PEM;

    private const TEST_PUBLIC_KEY_SHA256 = '06e3fd8fda29bb60ab59557de61edb0aecdb231134be30e75b455f8e1b792fa9';

    public function test_it_accepts_the_matching_der_public_key_fingerprint(): void
    {
        $this->assertTrue(
            ReleaseManifestKeyVerifier::matchesFingerprint(
                ['key' => self::TEST_PUBLIC_KEY_PEM],
                self::TEST_PUBLIC_KEY_SHA256
            )
        );
    }

    public function test_it_rejects_a_different_public_key_fingerprint(): void
    {
        $this->assertFalse(
            ReleaseManifestKeyVerifier::matchesFingerprint(
                ['key' => self::TEST_PUBLIC_KEY_PEM],
                str_repeat('0', 64)
            )
        );
    }

    public function test_it_rejects_missing_or_malformed_public_key_data(): void
    {
        $this->assertFalse(
            ReleaseManifestKeyVerifier::matchesFingerprint(
                [],
                self::TEST_PUBLIC_KEY_SHA256
            )
        );

        $this->assertFalse(
            ReleaseManifestKeyVerifier::matchesFingerprint(
                ['key' => 'not-a-pem-key'],
                self::TEST_PUBLIC_KEY_SHA256
            )
        );
    }
}
