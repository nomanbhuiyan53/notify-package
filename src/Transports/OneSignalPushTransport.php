<?php

namespace Bytezoro\Notify\Transports;

use Bytezoro\Notify\Contracts\ProviderTransport;
use Bytezoro\Notify\Transports\Concerns\InteractsWithProviderHttp;

class OneSignalPushTransport implements ProviderTransport
{
    use InteractsWithProviderHttp;

    public function sendWithCredentials(mixed $recipient, array $payload, array $credentials): void
    {
        $this->requireCredentials($credentials, ['app_id', 'api_key'], 'OneSignal');

        $body = [
            'app_id' => $credentials['app_id'],
            'include_subscription_ids' => array_values(array_map('strval', (array) $recipient)),
            'headings' => ['en' => (string) ($payload['title'] ?? '')],
            'contents' => ['en' => (string) ($payload['body'] ?? '')],
        ];

        if (! empty($payload['url'])) {
            $body['url'] = (string) $payload['url'];
        }

        if (! empty($payload['data']) && is_array($payload['data'])) {
            $body['data'] = $payload['data'];
        }

        $this->http()
            ->withHeaders(['Authorization' => 'Key '.$credentials['api_key']])
            ->post('https://api.onesignal.com/notifications', $body)
            ->throw();
    }
}
