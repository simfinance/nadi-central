<?php

namespace App\Services\Telemetry;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class LokiPushAdapter
{
    private const ALLOWED_LABELS = [
        'server_id',
        'application_id',
        'stream',
    ];

    private const SENSITIVE_KEYS = [
        'authorization',
        'proxy_authorization',
        'password',
        'passwd',
        'token',
        'access_token',
        'refresh_token',
        'id_token',
        'cookie',
        'set_cookie',
        'session',
        'secret',
        'api_key',
        'apikey',
        'private_key',
        'client_secret',
        'credential',
        'stack_trace',
        'trace',
    ];

    public function deliver(array $payload): TelemetryBackendDeliveryResult
    {
        $started = microtime(true);

        try
        {
            $entries = $this->buildEntries($payload);

            if ($entries === [])
            {
                return new TelemetryBackendDeliveryResult(
                    false,
                    false,
                    null,
                    'loki_no_supported_entries',
                    'Telemetry payload contained no supported Loki log entries.',
                    (int) round((microtime(true) - $started) * 1000)
                );
            }

            $baseUrl = rtrim((string) config(
                'nadi.telemetry_outbox.loki.url',
                ''
            ), '/');

            if ($baseUrl === '')
            {
                throw new RuntimeException('Loki Push endpoint is not configured.');
            }

            $request = Http::timeout(max(1, (int) config(
                'nadi.telemetry_outbox.http_timeout_seconds',
                10
            )))
                ->connectTimeout(max(1, (int) config(
                    'nadi.telemetry_outbox.connect_timeout_seconds',
                    3
                )))
                ->acceptJson();

            $token = (string) config(
                'nadi.telemetry_outbox.loki.token',
                ''
            );

            if ($token !== '')
            {
                $request = $request->withToken($token);
            }

            $tenant = (string) config(
                'nadi.telemetry_outbox.loki.tenant_id',
                ''
            );

            if ($tenant !== '')
            {
                $request = $request->withHeaders([
                    'X-Scope-OrgID' => $tenant,
                ]);
            }

            $response = $request->post(
                $baseUrl . '/loki/api/v1/push',
                [
                    'streams' => $entries,
                ]
            );

            $status = $response->status();

            if ($response->successful())
            {
                return new TelemetryBackendDeliveryResult(
                    true,
                    false,
                    $status,
                    '',
                    '',
                    (int) round((microtime(true) - $started) * 1000)
                );
            }

            $retryable = $status === 408
                || $status === 425
                || $status === 429
                || $status >= 500;

            return new TelemetryBackendDeliveryResult(
                false,
                $retryable,
                $status,
                'loki_http_' . $status,
                'Loki Push API returned HTTP ' . $status . '.',
                (int) round((microtime(true) - $started) * 1000)
            );
        }
        catch (Throwable $exception)
        {
            report($exception);

            return new TelemetryBackendDeliveryResult(
                false,
                true,
                null,
                'loki_transport_error',
                'Loki Push delivery failed.',
                (int) round((microtime(true) - $started) * 1000)
            );
        }
    }

    public function buildEntries(array $payload): array
    {
        if (!config('nadi.telemetry.logs_enabled', false))
        {
            return [];
        }

        $groups = [];

        foreach (($payload['records'] ?? []) as $record)
        {
            $streamName = (string) ($record['stream'] ?? '');

            if (
                !in_array(
                    $streamName,
                    ['nginx_error_logs', 'application_logs', 'application_events'],
                    true
                )
                || !TelemetryStreamRegistry::isLog($streamName)
            )
            {
                continue;
            }

            $data = $record['data'] ?? null;

            if (!is_array($data))
            {
                continue;
            }

            $timestamp = $this->timestampNanoseconds(
                $data['timestamp'] ?? $record['observed_at'] ?? null
            );

            $labels = [
                'stream' => $streamName,
            ];

            if (!empty($payload['server_id']))
            {
                $labels['server_id'] = (string) $payload['server_id'];
            }

            if (!empty($record['application_id']))
            {
                $labels['application_id'] = (string) $record['application_id'];
            }

            $labels = array_intersect_key(
                $labels,
                array_flip(self::ALLOWED_LABELS)
            );

            foreach ($labels as $key => $value)
            {
                if (
                    !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $key)
                    || !is_string($value)
                    || $value === ''
                    || strlen($value) > 64
                    || preg_match('/[^A-Za-z0-9_.:-]/', $value)
                )
                {
                    unset($labels[$key]);
                }
            }

            ksort($labels);

            $level = $streamName === 'nginx_error_logs'
                ? (string) ($data['severity'] ?? 'info')
                : (string) ($data['level'] ?? 'info');

            $line = [
                'level' => $level,
                'message' => $this->redactText(
                    (string) ($data['message'] ?? '')
                ),
            ];

            $context = [];
            if (is_array($data['context'] ?? null))
            {
                $context = $this->sanitizeContext($data['context']);
            }

            $encodedLine = json_encode(
                [
                    'level' => $line['level'],
                    'message' => $line['message'],
                ],
                JSON_THROW_ON_ERROR
                    | JSON_UNESCAPED_SLASHES
                    | JSON_INVALID_UTF8_SUBSTITUTE
            );

            $structuredMetadata = $this->stringMetadata(
                $context,
                in_array($streamName, ['application_logs', 'application_events'], true)
                    ? (string) ($data['channel'] ?? '')
                    : (string) ($data['source'] ?? 'nginx')
            );

            $groupKey = json_encode($labels, JSON_THROW_ON_ERROR);

            if (!isset($groups[$groupKey]))
            {
                $groups[$groupKey] = [
                    'stream' => $labels,
                    'values' => [],
                ];
            }

            $entry = [
                (string) $timestamp,
                $encodedLine,
            ];

            if ($structuredMetadata !== [])
            {
                $entry[] = $structuredMetadata;
            }

            $groups[$groupKey]['values'][] = $entry;
        }

        return array_values($groups);
    }

    private function sanitizeContext(array $context): array
    {
        $safe = [];

        foreach ($context as $key => $value)
        {
            $key = (string) $key;
            $normalizedKey = strtolower(str_replace('-', '_', $key));

            if (
                $key === ''
                || in_array($normalizedKey, self::SENSITIVE_KEYS, true)
                || preg_match('/password|secret|token|authorization|cookie|credential|private.?key/i', $key)
            )
            {
                continue;
            }

            if (is_string($value))
            {
                $safe[$key] = mb_substr(
                    $this->redactText($value),
                    0,
                    1024
                );
            }
            elseif (is_scalar($value))
            {
                $safe[$key] = (string) $value;
            }
        }

        return $safe;
    }

    private function stringMetadata(
        array $context,
        string $channel
    ): array
    {
        $metadata = [];

        if ($channel !== '')
        {
            $metadata['channel'] = mb_substr(
                $this->redactText($channel),
                0,
                100
            );
        }

        foreach ($context as $key => $value)
        {
            $normalized = preg_replace(
                '/[^a-zA-Z0-9_]/',
                '_',
                (string) $key
            );

            if (
                !is_string($normalized)
                || $normalized === ''
                || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $normalized)
            )
            {
                continue;
            }

            $metadata[$normalized] = mb_substr(
                (string) $value,
                0,
                1024
            );
        }

        return $metadata;
    }

    private function redactText(string $value): string
    {
        $patterns = [
            '/(authorization\s*[:=]\s*)(?:Bearer\s+)?([^\s,;]+)/i',
            '/(proxy-authorization\s*[:=]\s*)(?:Bearer\s+)?([^\s,;]+)/i',
            '/(cookie\s*[:=]\s*)([^\r\n]+)/i',
            '/(set-cookie\s*[:=]\s*)([^\r\n]+)/i',
            '/((?:access|refresh|id)_token|api[_-]?key|client_secret|password|passwd|secret)\s*[:=]\s*([^\s,;]+)/i',
            '/\bBearer\s+[A-Za-z0-9._~+\/-]+=*/i',
        ];

        $replacements = [
            '$1[REDACTED]',
            '$1[REDACTED]',
            '$1[REDACTED]',
            '$1[REDACTED]',
            '$1=[REDACTED]',
            'Bearer [REDACTED]',
        ];

        return preg_replace($patterns, $replacements, $value) ?? '[REDACTED]';
    }

    private function timestampNanoseconds(mixed $timestamp): int
    {
        if (!is_string($timestamp) || trim($timestamp) === '')
        {
            throw new RuntimeException('Log observation timestamp is missing.');
        }

        try
        {
            $date = new \DateTimeImmutable($timestamp);
        }
        catch (Throwable $exception)
        {
            throw new RuntimeException('Log observation timestamp is invalid.');
        }

        return ((int) $date->format('U') * 1000000000)
            + ((int) $date->format('u') * 1000);
    }
}
