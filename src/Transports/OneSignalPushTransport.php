<?php

namespace Bytezoro\Notify\Transports;

use Bytezoro\Notify\Contracts\ProviderTransport;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class OneSignalPushTransport implements ProviderTransport
{
    public function sendWithCredentials(mixed $recipient, array $payload, array $credentials): void
    {
        foreach (['app_id', 'api_key'] as $key) {
            if (! isset($credentials[$key]) || $credentials[$key] === '') {
                throw new InvalidArgumentException("OneSignal requires [{$key}].");
            }
        }

        Http::withHeaders(['Authorization' => 'Key '.$credentials['api_key']])
            ->post('https://api.onesignal.com/notifications', [
                'app_id' => $credentials['app_id'],
                'include_subscription_ids' => array_values((array) $recipient),
                'headings' => ['en' => $payload['title'] ?? ''],
                'contents' => ['en' => $payload['body'] ?? ''],
                'url' => $payload['url'] ?? null,
                'data' => $payload['data'] ?? [],
            ])
            ->throw();
    }
}
