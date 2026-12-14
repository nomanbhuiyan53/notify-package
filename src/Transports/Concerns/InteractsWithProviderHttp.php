<?php

namespace Bytezoro\Notify\Transports\Concerns;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

trait InteractsWithProviderHttp
{
    /**
     * @param  array<string, mixed>  $credentials
     * @param  array<int, string>  $keys
     */
    protected function requireCredentials(array $credentials, array $keys, string $provider): void
    {
        foreach ($keys as $key) {
            if (! isset($credentials[$key]) || $credentials[$key] === '') {
                throw new InvalidArgumentException("The {$provider} provider requires [{$key}].");
            }
        }
    }

    protected function http(): PendingRequest
    {
        $timeout = max(1, (int) config('notifications.http.timeout', 10));
        $request = Http::timeout($timeout);
        $retryTimes = (int) config('notifications.http.retry_times', 0);

        if ($retryTimes > 0) {
            $retrySleepMs = max(0, (int) config('notifications.http.retry_sleep_ms', 100));
            $request = $request->retry($retryTimes, $retrySleepMs);
        }

        return $request;
    }

    /**
     * Deliver to every recipient without letting one failure abort the rest of the batch.
     *
     * @param  callable(mixed): void  $callback
     */
    protected function eachRecipient(mixed $recipient, callable $callback): void
    {
        $failures = [];

        foreach ((array) $recipient as $target) {
            if ($target === null || $target === '') {
                continue;
            }

            try {
                $callback($target);
            } catch (Throwable $exception) {
                $failures[] = $exception;
            }
        }

        if (count($failures) === 1) {
            throw $failures[0];
        }

        if ($failures !== []) {
            $messages = array_map(
                static fn (Throwable $exception): string => $exception->getMessage(),
                $failures,
            );

            throw new RuntimeException(sprintf(
                'Notification delivery failed for %d recipient(s): %s',
                count($failures),
                implode('; ', $messages),
            ), 0, $failures[0]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    protected function stringifyMap(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            $result[(string) $key] = is_scalar($value) || $value === null
                ? (string) $value
                : json_encode($value, JSON_THROW_ON_ERROR);
        }

        return $result;
    }
}
