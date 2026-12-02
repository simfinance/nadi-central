<?php

namespace App\\Http\\Controllers\\Api\\V1\\Nadi;

use App\\Http\\Controllers\\Controller;
use App\\Services\\Release\\ReleaseManifestKeyVerifier;
use Illuminate\\Support\\Facades\\Log;
use Symfony\\Component\\HttpFoundation\\Response;
use Throwable;

class ReleaseManifestController extends Controller
{
    private const PRIVATE_KEY_PATH = '/etc/nadi-central/release-signing/release-signing-private.pem';

    private const KEY_ID = 'nadi-agent-release-2026-01';

    private const EXPECTED_PUBLIC_KEY_SHA256 = '91d063a323ffb7feaad3e4bf39d750ec339b2206b74f762d11e1f291267a49e1';

    public function show(): Response
    {
        if (! config('nadi.release_manifest.enabled', false))
        {
            return response()->json([
                'success' => false,
                'message' => 'Agent release distribution is disabled until the release assets are published and verified.',
            ], 503, [
                'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        try
        {
            $manifest = [
                'schema_version' => 1,
                'product' => 'nadi-agent',
                'key_id' => self::KEY_ID,
                'version' => '0.7.6-rc.1',
                'protocol_version' => 1,
                'released_at' => '2026-12-01T02:48:24Z',
                'artifacts' => [
                    [
                        'os' => 'linux',
                        'architecture' => 'amd64',
                        'filename' => 'nadi-agent-linux-amd64',
                        'url' => 'https://github.com/simfinance/nadi-agent/releases/download/v0.7.6-rc.1/nadi-agent-linux-amd64',
                        'sha256' => '3909b9b061c7878e3b877c5339b7e6d49a29fe13f6208258fb17069ed3a320ae',
                    ],
                    [
                        'os' => 'linux',
                        'architecture' => 'arm64',
                        'filename' => 'nadi-agent-linux-arm64',
                        'url' => 'https://github.com/simfinance/nadi-agent/releases/download/v0.7.6-rc.1/nadi-agent-linux-arm64',
                        'sha256' => '92cc572a83d551d40a89c7e86426f163ba2ae7455c674371d229df22ac781e76',
                    ],
                ],
            ];

            $manifestJson = json_encode(
                $manifest,
                JSON_UNESCAPED_SLASHES
                    | JSON_UNESCAPED_UNICODE
                    | JSON_THROW_ON_ERROR
            );

            if (!is_readable(self::PRIVATE_KEY_PATH))
            {
                return $this->signingUnavailable();
            }

            $privateKeyPem = file_get_contents(self::PRIVATE_KEY_PATH);

            if ($privateKeyPem === false)
            {
                return $this->signingUnavailable();
            }

            $privateKey = openssl_pkey_get_private($privateKeyPem);

            if ($privateKey === false)
            {
                return $this->signingUnavailable();
            }

            $keyDetails = openssl_pkey_get_details($privateKey);

            if (
                $keyDetails === false
                || !defined('OPENSSL_KEYTYPE_ED25519')
                || $keyDetails['type'] !== OPENSSL_KEYTYPE_ED25519
            )
            {
                return $this->signingUnavailable();
            }

            if (!ReleaseManifestKeyVerifier::matchesFingerprint(
                $keyDetails,
                self::EXPECTED_PUBLIC_KEY_SHA256
            ))
            {
                return $this->signingUnavailable();
            }

            $signature = '';

            $signed = openssl_sign(
                $manifestJson,
                $signature,
                $privateKey,
                0
            );

            if (!$signed || $signature === '')
            {
                return $this->signingUnavailable();
            }

            return response($manifestJson, 200, [
                'Content-Type' => 'application/json; charset=utf-8',
                'X-NADI-Manifest-Signature' => base64_encode($signature),
                'Cache-Control' => 'public, max-age=300',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }
        catch (Throwable $exception)
        {
            Log::error('NADI release manifest signing failed.', [
                'exception' => $exception::class,
            ]);

            return $this->signingUnavailable();
        }
    }

    private function signingUnavailable(): Response
    {
        return response()->json([
            'success' => false,
            'message' => 'Release manifest is temporarily unavailable.',
        ], 503, [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
