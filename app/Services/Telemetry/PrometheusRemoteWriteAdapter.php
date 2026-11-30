<?php

namespace App\Services\Telemetry;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class PrometheusRemoteWriteAdapter
{
    private const METRIC_FIELDS = [
        'server_metrics' => [
            'cpu.usage_percent' => ['nadi_server_cpu_usage_percent', 'gauge'],
            'memory.usage_percent' => ['nadi_server_memory_usage_percent', 'gauge'],
            'memory.total_bytes' => ['nadi_server_memory_bytes', 'gauge', 'state' => 'total'],
            'memory.used_bytes' => ['nadi_server_memory_bytes', 'gauge', 'state' => 'used'],
            'memory.available_bytes' => ['nadi_server_memory_bytes', 'gauge', 'state' => 'available'],
            'load_average.one_minute' => ['nadi_server_load_average', 'gauge', 'period' => '1m'],
            'load_average.five_minutes' => ['nadi_server_load_average', 'gauge', 'period' => '5m'],
            'load_average.fifteen_minutes' => ['nadi_server_load_average', 'gauge', 'period' => '15m'],
            'uptime_seconds' => ['nadi_server_uptime_seconds', 'gauge'],
        ],
        'application_metrics' => [
            'probe_up' => ['nadi_application_probe_up', 'gauge'],
            'probe_latency_ms' => ['nadi_application_probe_latency_milliseconds', 'gauge'],
        ],
        'database_metrics' => [
            'latency_ms' => ['laravel_db_connection_duration_seconds', 'gauge', 'scale' => 'milliseconds_to_seconds'],
        ],
    ];

    public function deliver(array $payload): TelemetryBackendDeliveryResult
    {
        $started = microtime(true);

        try
        {
            $writeRequest = $this->buildWriteRequest($payload);

            if ($writeRequest['timeseries'] === [])
            {
                return new TelemetryBackendDeliveryResult(
                    false,
                    false,
                    null,
                    'prometheus_no_mapped_samples',
                    'Telemetry payload contained no Prometheus-mapped samples.',
                    (int) round((microtime(true) - $started) * 1000)
                );
            }

            $baseUrl = rtrim((string) config(
                'nadi.telemetry_outbox.prometheus.url',
                ''
            ), '/');

            if ($baseUrl === '')
            {
                throw new RuntimeException('Prometheus Remote Write endpoint is not configured.');
            }

            $request = Http::timeout(max(1, (int) config(
                'nadi.telemetry_outbox.http_timeout_seconds',
                10
            )))
                ->connectTimeout(max(1, (int) config(
                    'nadi.telemetry_outbox.connect_timeout_seconds',
                    3
                )))
                ->withHeaders([
                    'Content-Type' => 'application/x-protobuf',
                    'Content-Encoding' => 'snappy',
                    'User-Agent' => 'NADI-Central/1.0',
                    'X-Prometheus-Remote-Write-Version' => '0.1.0',
                ]);

            $token = (string) config(
                'nadi.telemetry_outbox.prometheus.token',
                ''
            );

            if ($token !== '')
            {
                $request = $request->withToken($token);
            }

            $response = $request->withBody(
                $writeRequest['body'],
                'application/x-protobuf'
            )->post($baseUrl . '/api/v1/write');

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
                'prometheus_http_' . $status,
                'Prometheus Remote Write returned HTTP ' . $status . '.',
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
                'prometheus_transport_error',
                'Prometheus Remote Write delivery failed.',
                (int) round((microtime(true) - $started) * 1000)
            );
        }
    }

    public function buildWriteRequest(array $payload): array
    {
        $series = [];

        foreach (($payload['records'] ?? []) as $record)
        {
            $stream = (string) ($record['stream'] ?? '');
            $fields = self::METRIC_FIELDS[$stream] ?? [];
            $recordData = $record['data'] ?? null;
            $data = is_array($recordData)
                ? ($recordData['data'] ?? $recordData)
                : null;

            if (!is_array($data))
            {
                continue;
            }

            $timestamp = $this->timestampMilliseconds(
                $record['observed_at'] ?? null
            );
            $labels = $this->stableLabels($record, $payload);

            foreach ($fields as $field => $definition)
            {
                $value = $this->nestedValue($data, $field);

                if (!is_numeric($value) || !is_finite((float) $value))
                {
                    continue;
                }

                if (($definition['scale'] ?? null) === 'milliseconds_to_seconds')
                {
                    $value = (float) $value / 1000;
                }

                $metricLabels = $labels;
                foreach (array_slice($definition, 2, null, true) as $label => $labelValue)
                {
                    if (is_string($label))
                    {
                        $metricLabels[$label] = (string) $labelValue;
                    }
                }

                $metricLabels['__name__'] = $definition[0];
                ksort($metricLabels);

                $series[] = [
                    'labels' => $metricLabels,
                    'samples' => [
                        [
                            'value' => (float) $value,
                            'timestamp' => $timestamp,
                        ],
                    ],
                ];
            }
        }

        $series = $this->mergeSeries($series);
        $protobuf = $this->encodeWriteRequest($series);

        return [
            'timeseries' => $series,
            'body' => $this->snappyBlockEncode($protobuf),
            'protobuf' => $protobuf,
        ];
    }

    private function nestedValue(array $data, string $path): mixed
    {
        $value = $data;

        foreach (explode('.', $path) as $segment)
        {
            if (!is_array($value) || !array_key_exists($segment, $value))
            {
                return null;
            }

            $value = $value[$segment];
        }

        return $value;
    }

    private function stableLabels(
        array $record,
        array $payload
    ): array
    {
        $labels = [
            'agent_id' => (string) ($payload['agent_id'] ?? ''),
            'server_id' => (string) ($payload['server_id'] ?? ''),
            'stream' => (string) ($record['stream'] ?? ''),
        ];

        if (!empty($record['application_id']))
        {
            $labels['application_id'] = (string) $record['application_id'];
        }

        foreach ($labels as $key => $value)
        {
            if (
                $value === ''
                || strlen($value) > 64
                || preg_match('/[^A-Za-z0-9_.:-]/', $value)
            )
            {
                unset($labels[$key]);
            }
        }

        ksort($labels);

        return $labels;
    }

    private function timestampMilliseconds(mixed $timestamp): int
    {
        if (!is_string($timestamp) || trim($timestamp) === '')
        {
            throw new RuntimeException('Metric source observation timestamp is missing.');
        }

        try
        {
            $date = new \DateTimeImmutable($timestamp);
        }
        catch (Throwable $exception)
        {
            throw new RuntimeException('Metric source observation timestamp is invalid.');
        }

        return ((int) $date->format('U') * 1000)
            + (int) floor((int) $date->format('u') / 1000);
    }

    private function mergeSeries(array $series): array
    {
        $merged = [];

        foreach ($series as $item)
        {
            $key = json_encode($item['labels'], JSON_THROW_ON_ERROR);

            if (!isset($merged[$key]))
            {
                $merged[$key] = [
                    'labels' => $item['labels'],
                    'samples' => [],
                ];
            }

            array_push($merged[$key]['samples'], ...$item['samples']);
        }

        foreach ($merged as &$item)
        {
            usort(
                $item['samples'],
                fn (array $left, array $right) => $left['timestamp'] <=> $right['timestamp']
            );
        }
        unset($item);

        return array_values($merged);
    }

    private function encodeWriteRequest(array $series): string
    {
        $request = '';

        foreach ($series as $timeSeries)
        {
            $timeSeriesMessage = '';

            foreach ($timeSeries['labels'] as $name => $value)
            {
                $labelMessage = $this->lengthDelimited(1, (string) $name)
                    . $this->lengthDelimited(2, (string) $value);

                $timeSeriesMessage .= $this->lengthDelimited(
                    1,
                    $labelMessage
                );
            }

            foreach ($timeSeries['samples'] as $sample)
            {
                $sampleMessage = $this->fixed64(1, (float) $sample['value'])
                    . $this->varintField(2, (int) $sample['timestamp']);

                $timeSeriesMessage .= $this->lengthDelimited(
                    2,
                    $sampleMessage
                );
            }

            $request .= $this->lengthDelimited(1, $timeSeriesMessage);
        }

        return $request;
    }

    private function snappyBlockEncode(string $input): string
    {
        $length = strlen($input);
        $encoded = $this->varint($length);

        for ($offset = 0; $offset < $length;)
        {
            $chunkLength = min(65536, $length - $offset);
            $literalLength = $chunkLength - 1;

            if ($literalLength < 60)
            {
                $encoded .= chr($literalLength << 2);
            }
            else
            {
                $bytes = 1;
                $remaining = $literalLength;

                while ($remaining > 0xff)
                {
                    $bytes++;
                    $remaining >>= 8;
                }

                $encoded .= chr((59 + $bytes) << 2);
                $encoded .= substr(
                    pack('V', $literalLength),
                    0,
                    $bytes
                );
            }

            $encoded .= substr($input, $offset, $chunkLength);
            $offset += $chunkLength;
        }

        return $encoded;
    }

    private function lengthDelimited(
        int $field,
        string $value
    ): string
    {
        return $this->varint(($field << 3) | 2)
            . $this->varint(strlen($value))
            . $value;
    }

    private function fixed64(
        int $field,
        float $value
    ): string
    {
        return $this->varint(($field << 3) | 1)
            . pack('e', $value);
    }

    private function varintField(
        int $field,
        int $value
    ): string
    {
        return $this->varint($field << 3)
            . $this->varint($value);
    }

    private function varint(int $value): string
    {
        $bytes = '';

        while ($value > 0x7f)
        {
            $bytes .= chr(($value & 0x7f) | 0x80);
            $value >>= 7;
        }

        return $bytes . chr($value);
    }
}
