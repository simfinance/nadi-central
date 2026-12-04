<?php

namespace App\Http\Controllers\Api\V1\Nadi;

use App\Http\Controllers\Controller;
use App\Services\Release\ReleaseManifestKeyVerifier;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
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
                'version' => '0.7.6-rc.2',
                'protocol_version' => 1,
                'released_at' => '2026-12-04T03:55:40Z',
                'artifacts' => [
                    [
                        'os' => 'linux',
                        'architecture' => 'amd64',
                        'filename' => 'nadi-agent-linux-amd64',
                        'url' => 'https://github.com/simfinance/nadi-agent/releases/download/v0.7.6-rc.2/nadi-agent-linux-amd64',
                        'sha256' => '8b7a6d0cca88094751fe55a887bf4d5cce37ad647737d71362c77a5abfd21b9d',
                    ],
                    [
                        'os' => 'linux',
                        'architecture' => 'arm64',
                        'filename' => 'nadi-agent-linux-arm64',
                        'url' => 'https://github.com/simfinance/nadi-agent/releases/download/v0.7.6-rc.2/nadi-agent-linux-arm64',
                        'sha256' => 'e58b8d9560cc96855c046026b42194a5cf50daef85d202c62e0684176e8a58bb',
                    ],
                ],
                'host_bootstrap' => [
                    'artifacts' => [
                        [
                            'os' => 'linux',
                            'architecture' => 'amd64',
                            'filename' => 'nadi-apt-bootstrap-linux-amd64',
                            'url' => 'https://github.com/simfinance/nadi-agent/releases/download/v0.7.6-rc.2/nadi-apt-bootstrap-linux-amd64',
                            'sha256' => '413b8b35f65a890895287926e9b16cb6d30ff1d9862092594cb72e33894c4bf3',
                        ],
                        [
                            'os' => 'linux',
                            'architecture' => 'arm64',
                            'filename' => 'nadi-apt-bootstrap-linux-arm64',
                            'url' => 'https://github.com/simfinance/nadi-agent/releases/download/v0.7.6-rc.2/nadi-apt-bootstrap-linux-arm64',
                            'sha256' => 'afd95eefa65993fe46346548cac0d26fe28138fc8ccbf62761d0324bf56faa01',
                        ],
                    ],
                    'keyring' => [
                        'filename' => 'nadi-archive-keyring.gpg',
                        'url' => 'https://github.com/simfinance/nadi-agent/releases/download/v0.7.6-rc.2/nadi-archive-keyring.gpg',
                        'sha256' => '41f1935a3edab9b356832181102e36c914f71898380ff07636c92044801e8006',
                    ],
                    'source' => [
                        'filename' => 'nadi.list',
                        'url' => 'https://github.com/simfinance/nadi-agent/releases/download/v0.7.6-rc.2/nadi.list',
                        'sha256' => '9274005188d46ce1f0f9362093b81d1f5ff17027f6b21ea64b5a6b34574ce777',
                    ],
                ],
            ];

            $bootstrapAssets = [
                ...$manifest['host_bootstrap']['artifacts'],
                $manifest['host_bootstrap']['keyring'],
                $manifest['host_bootstrap']['source'],
            ];

            foreach ($bootstrapAssets as $asset) {
                if (
                    ! is_array($asset)
                    || ! is_string($asset['sha256'] ?? null)
                    || ! preg_match('/^[a-f0-9]{64}$/D', $asset['sha256'])
                ) {
                    return $this->signingUnavailable();
                }
            }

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
