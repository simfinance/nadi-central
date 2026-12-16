<?php

namespace App\Http\Controllers\Api\V1\Nadi;

use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\Response;

class ReleaseManifestController extends Controller
{
    public function show(): Response
    {
        $manifest = [
            'schema_version' => 1,
            'product' => 'nadi-agent',
            'version' => '0.7.6-rc.3',
            'protocol_version' => 1,
            'released_at' => '2026-12-06T01:56:29Z',
            'artifacts' => [
                [
                    'os' => 'linux',
                    'architecture' => 'amd64',
                    'filename' => 'nadi-agent-linux-amd64',
                    'url' => 'https://github.com/simfinance/nadi-agent/releases/download/v0.7.6-rc.3/nadi-agent-linux-amd64',
                ],
                [
                    'os' => 'linux',
                    'architecture' => 'arm64',
                    'filename' => 'nadi-agent-linux-arm64',
                    'url' => 'https://github.com/simfinance/nadi-agent/releases/download/v0.7.6-rc.3/nadi-agent-linux-arm64',
                ],
            ],
        ];

        return response()->json($manifest, 200, [
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
