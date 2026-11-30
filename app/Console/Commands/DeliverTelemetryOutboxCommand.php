<?php

namespace App\Console\Commands;

use App\Services\Telemetry\LokiPushAdapter;
use App\Services\Telemetry\PrometheusRemoteWriteAdapter;
use App\Services\Telemetry\TelemetryOutboxDispatcher;
use Illuminate\Console\Command;
use Throwable;

class DeliverTelemetryOutboxCommand extends Command
{
    protected $signature = 'nadi:telemetry-outbox:deliver
                            {backend : prometheus or loki}
                            {--limit=25 : Maximum deliveries to claim}
                            {--sleep=5 : Seconds to sleep when no delivery is available}';

    protected $description = 'Deliver one telemetry outbox backend independently.';

    public function handle(
        TelemetryOutboxDispatcher $dispatcher,
        PrometheusRemoteWriteAdapter $prometheus,
        LokiPushAdapter $loki
    ): int
    {
        $backend = (string) $this->argument('backend');

        if (!in_array($backend, ['prometheus', 'loki'], true))
        {
            $this->error('Backend must be prometheus or loki.');

            return self::INVALID;
        }

        if ($backend === 'loki' && !config('nadi.telemetry.logs_enabled', false))
        {
            $this->info('Loki delivery is disabled by configuration.');

            return self::SUCCESS;
        }

        $limit = max(1, (int) $this->option('limit'));
        $sleepSeconds = max(1, min(60, (int) $this->option('sleep')));
        $processed = 0;
        $failed = 0;

        while (true)
        {
            $deliveries = $dispatcher->claim($backend, $limit);

            if ($deliveries === [])
            {
                if ($this->option('no-interaction'))
                {
                    break;
                }

                sleep($sleepSeconds);

                continue;
            }

            foreach ($deliveries as $delivery)
            {
                try
                {
                    $result = $backend === 'prometheus'
                        ? $prometheus->deliver($delivery->payload)
                        : $loki->deliver($delivery->payload);

                    if ($result->accepted)
                    {
                        $acknowledged = $dispatcher->acknowledge(
                            $delivery->id,
                            $delivery->lease_token,
                            $result->httpStatus,
                            $result->durationMilliseconds
                        );

                        if (!$acknowledged)
                        {
                            $failed++;

                            report(new \RuntimeException(
                                'Outbox acknowledgement lost its lease.'
                            ));
                        }
                    }
                    else
                    {
                        $failureRecorded = $dispatcher->fail(
                            $delivery->id,
                            $delivery->lease_token,
                            $result->errorCode,
                            $result->errorMessage,
                            $result->retryable,
                            $result->httpStatus
                        );

                        if (!$failureRecorded)
                        {
                            report(new \\RuntimeException(
                                'Outbox failure update lost its lease.'
                            ));
                        }

                        $failed++;
                    }
                }
                catch (Throwable $exception)
                {
                    report($exception);

                    $failureRecorded = $dispatcher->fail(
                        $delivery->id,
                        $delivery->lease_token,
                        'worker_exception',
                        'Telemetry backend worker failed.',
                        true
                    );

                    if (!$failureRecorded)
                    {
                        report(new \\RuntimeException(
                            'Outbox exception update lost its lease.'
                        ));
                    }

                    $failed++;
                }

                $processed++;
            }

            $this->line(sprintf(
                '%s: processed=%d failed=%d',
                $backend,
                $processed,
                $failed
            ));
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
