<?php

namespace App\Services\Telemetry;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TelemetryOutboxDispatcher
{
    public function claim(
        string $backend,
        int $limit = 25,
        ?int $leaseSeconds = null
    ): array
    {
        $this->assertBackend($backend);

        $limit = max(1, min($limit, (int) config(
            'nadi.telemetry_outbox.max_batch_size',
            100
        )));

        $leaseSeconds = max(5, $leaseSeconds ?? (int) config(
            'nadi.telemetry_outbox.lease_seconds',
            60
        ));

        return DB::transaction(function () use (
            $backend,
            $limit,
            $leaseSeconds
        )
        {
            $now = now('UTC');
            $nowValue = $now->format('Y-m-d H:i:s.u');

            $expiredRows = DB::table('nadi_telemetry_outbox')
                ->where('backend', $backend)
                ->where('status', 'processing')
                ->where('lease_expires_at', '<=', $nowValue)
                ->orderBy('lease_expires_at')
                ->limit($limit)
                ->lock('FOR UPDATE SKIP LOCKED')
                ->get();

            foreach ($expiredRows as $row)
            {
                $attempts = (int) $row->attempts;
                $maxAttempts = (int) ($row->max_attempts ?? config(
                    'nadi.telemetry_outbox.max_attempts',
                    12
                ));

                $firstAttempt = $row->first_attempted_at
                    ? Carbon::parse($row->first_attempted_at, 'UTC')
                    : $now->copy();

                $ageExceeded = $firstAttempt
                    ->addHours((int) config(
                        'nadi.telemetry_outbox.max_retry_age_hours',
                        72
                    ))
                    ->lte($now);

                $quarantine = $attempts >= $maxAttempts || $ageExceeded;

                DB::table('nadi_telemetry_outbox')
                    ->where('id', $row->id)
                    ->where('status', 'processing')
                    ->where('lease_token', $row->lease_token)
                    ->update([
                        'status' => $quarantine ? 'quarantined' : 'retry_wait',
                        'lease_token' => null,
                        'lease_expires_at' => null,
                        'available_at' => $nowValue,
                        'quarantined_at' => $quarantine ? $nowValue : null,
                        'last_error_code' => 'lease_expired',
                        'last_error_message' => 'Delivery lease expired before completion.',
                        'updated_at' => $nowValue,
                    ]);
            }

            $rows = DB::table('nadi_telemetry_outbox')
                ->where('backend', $backend)
                ->whereIn('status', ['pending', 'retry_wait'])
                ->where('available_at', '<=', $nowValue)
                ->orderBy('available_at')
                ->orderBy('created_at')
                ->limit($limit)
                ->lock('FOR UPDATE SKIP LOCKED')
                ->get();

            $claimed = [];

            foreach ($rows as $row)
            {
                $leaseToken = (string) Str::uuid();
                $expiresAt = $now->copy()
                    ->addSeconds($leaseSeconds)
                    ->format('Y-m-d H:i:s.u');

                DB::table('nadi_telemetry_outbox')
                    ->where('id', $row->id)
                    ->update([
                        'status' => 'processing',
                        'lease_token' => $leaseToken,
                        'lease_expires_at' => $expiresAt,
                        'attempts' => DB::raw('attempts + 1'),
                        'first_attempted_at' => $row->first_attempted_at ?? $nowValue,
                        'last_attempted_at' => $nowValue,
                        'updated_at' => $nowValue,
                    ]);

                $claimed[] = (object) [
                    'id' => $row->id,
                    'backend' => $backend,
                    'payload' => json_decode(
                        $row->payload,
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    ),
                    'attempts' => (int) $row->attempts + 1,
                    'max_attempts' => (int) ($row->max_attempts ?? config(
                        'nadi.telemetry_outbox.max_attempts',
                        12
                    )),
                    'lease_token' => $leaseToken,
                    'lease_expires_at' => $expiresAt,
                ];
            }

            return $claimed;
        }, 3);
    }

    public function acknowledge(
        string $id,
        string $leaseToken,
        ?int $httpStatus,
        int $durationMilliseconds
    ): bool
    {
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        return DB::table('nadi_telemetry_outbox')
            ->where('id', $id)
            ->where('status', 'processing')
            ->where('lease_token', $leaseToken)
            ->where('lease_expires_at', '>', $now)
            ->update([
                'status' => 'delivered',
                'delivered_at' => $now,
                'lease_token' => null,
                'lease_expires_at' => null,
                'last_http_status' => $httpStatus,
                'delivery_duration_ms' => max(0, $durationMilliseconds),
                'last_error_code' => null,
                'last_error_message' => null,
                'updated_at' => $now,
            ]) === 1;
    }

    public function fail(
        string $id,
        string $leaseToken,
        string $errorCode,
        string $errorMessage,
        bool $retryable,
        ?int $httpStatus = null
    ): bool
    {
        return DB::transaction(function () use (
            $id,
            $leaseToken,
            $errorCode,
            $errorMessage,
            $retryable,
            $httpStatus
        )
        {
            $now = now('UTC');
            $nowValue = $now->format('Y-m-d H:i:s.u');

            $row = DB::table('nadi_telemetry_outbox')
                ->where('id', $id)
                ->where('status', 'processing')
                ->where('lease_token', $leaseToken)
                ->where('lease_expires_at', '>', $nowValue)
                ->lockForUpdate()
                ->first();

            if (!$row)
            {
                return false;
            }

            $attempts = (int) $row->attempts;
            $maxAttempts = (int) ($row->max_attempts ?? config(
                'nadi.telemetry_outbox.max_attempts',
                12
            ));

            $firstAttempt = $row->first_attempted_at
                ? Carbon::parse($row->first_attempted_at, 'UTC')
                : $now->copy();

            $ageExceeded = $firstAttempt
                ->addHours((int) config(
                    'nadi.telemetry_outbox.max_retry_age_hours',
                    72
                ))
                ->lte($now);

            $quarantine = !$retryable || $attempts >= $maxAttempts || $ageExceeded;
            $delay = $this->retryDelay($attempts);

            $safeMessage = mb_substr(
                preg_replace('/[\r\n\t]+/', ' ', $errorMessage) ?? 'Delivery failed.',
                0,
                1000
            );

            $updated = DB::table('nadi_telemetry_outbox')
                ->where('id', $id)
                ->where('status', 'processing')
                ->where('lease_token', $leaseToken)
                ->where('lease_expires_at', '>', $nowValue)
                ->update([
                    'status' => $quarantine ? 'quarantined' : 'retry_wait',
                    'available_at' => $quarantine
                        ? $nowValue
                        : $now->copy()->addSeconds($delay)->format('Y-m-d H:i:s.u'),
                    'lease_token' => null,
                    'lease_expires_at' => null,
                    'quarantined_at' => $quarantine ? $nowValue : null,
                    'last_error_code' => mb_substr($errorCode, 0, 100),
                    'last_error_message' => $safeMessage,
                    'last_http_status' => $httpStatus,
                    'updated_at' => $nowValue,
                ]);

            return $updated === 1;
        }, 3);
    }

    private function retryDelay(int $attempts): int
    {
        $base = max(1, (int) config('nadi.telemetry_outbox.retry_base_seconds', 5));
        $maximum = max($base, (int) config('nadi.telemetry_outbox.retry_max_seconds', 900));
        $exponent = min(20, max(0, $attempts - 1));
        $bounded = min($maximum, $base * (2 ** $exponent));
        $jitter = random_int(0, max(1, (int) floor($bounded * 0.2)));

        return min($maximum, $bounded + $jitter);
    }

    private function assertBackend(string $backend): void
    {
        if (!in_array($backend, ['prometheus', 'loki'], true))
        {
            throw new \InvalidArgumentException('Unsupported telemetry backend.');
        }
    }
}
