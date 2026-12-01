<?php

namespace App\Services\Release;

final class ReleaseManifestKeyVerifier
{
    public static function matchesFingerprint(
        array $keyDetails,
        string $expectedSha256
    ): bool
    {
        $publicKeyPem = $keyDetails['key'] ?? null;

        if (!is_string($publicKeyPem) || $publicKeyPem === '')
        {
            return false;
        }

        $publicKeyBase64 = preg_replace(
            '/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/',
            '',
            $publicKeyPem
        );

        if (!is_string($publicKeyBase64) || $publicKeyBase64 === '')
        {
            return false;
        }

        $publicKeyDer = base64_decode($publicKeyBase64, true);

        if ($publicKeyDer === false)
        {
            return false;
        }

        $actualSha256 = hash('sha256', $publicKeyDer);

        return hash_equals(
            strtolower($expectedSha256),
            $actualSha256
        );
    }
}
