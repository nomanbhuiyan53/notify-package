<?php

namespace Bytezoro\Notify\Transports;

use Bytezoro\Notify\Contracts\ProviderTransport;
use Bytezoro\Notify\Transports\Concerns\InteractsWithProviderHttp;

class PusherBeamsTransport implements ProviderTransport
{
    use InteractsWithProviderHttp;

    public function sendWithCredentials(mixed $recipient, array $payload, array $credentials): void
    {
        $this->requireCredentials($credentials, ['instance_id', 'secret_key'], 'Pusher Beams');

        $instanceId = $credentials['instance_id'];
        $url = sprintf(
            'https://%s.pushnotifications.pusher.com/publish_api/v1/instances/%s/publishes',
            rawurlencode($instanceId),
            rawurlencode($instanceId),
        );

        $title = (string) ($payload['title'] ?? '');
        $bodyText = (string) ($payload['body'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        $fcm = [
            'notification' => [
                'title' => $title,
                'body' => $bodyText,
            ],
        ];

        if ($data !== []) {
            $fcm['data'] = $this->stringifyMap($data);
        }

        $webNotification = [
            'title' => $title,
            'body' => $bodyText,
        ];

        if (! empty($payload['url'])) {
            $webNotification['deep_link'] = (string) $payload['url'];
        }

        $web = ['notification' => $webNotification];
        $webData = array_filter(
            $data,
            static fn ($value, $key): bool => $key !== 'pusher',
            ARRAY_FILTER_USE_BOTH,
        );

        if ($webData !== []) {
            $web['data'] = $webData;
        }

        $this->http()
            ->withToken($credentials['secret_key'])
            ->post($url, [
                'interests' => array_values(array_map('strval', (array) $recipient)),
                'apns' => [
                    'aps' => [
                        'alert' => [
                            'title' => $title,
                            'body' => $bodyText,
                        ],
                    ],
                ],
                'fcm' => $fcm,
                'web' => $web,
            ])
            ->throw();
    }
}
