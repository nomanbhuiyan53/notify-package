<?php

namespace Bytezoro\Notify\Transports;

use Bytezoro\Notify\Contracts\ProviderTransport;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class PusherBeamsTransport implements ProviderTransport
{
    public function sendWithCredentials(mixed $recipient, array $payload, array $credentials): void
    {
        foreach (['instance_id', 'secret_key'] as $key) {
            if (! isset($credentials[$key]) || $credentials[$key] === '') {
                throw new InvalidArgumentException("Pusher Beams requires [{$key}].");
            }
        }

        $instanceId = $credentials['instance_id'];
        $url = sprintf(
            'https://%s.pushnotifications.pusher.com/publish_api/v1/instances/%s/publishes',
            rawurlencode($instanceId),
            rawurlencode($instanceId),
        );

        Http::withToken($this->token($instanceId, $credentials['secret_key']))
            ->post($url, [
                'interests' => array_values((array) $recipient),
                'publish' => [
                    'apns' => [
                        'aps' => [
                            'alert' => [
                                'title' => $payload['title'] ?? '',
                                'body' => $payload['body'] ?? '',
                            ],
                        ],
                    ],
                    'fcm' => [
                        'notification' => [
                            'title' => $payload['title'] ?? '',
                            'body' => $payload['body'] ?? '',
                        ],
                        'data' => $payload['data'] ?? [],
                    ],
                ],
            ])
            ->throw();
    }

    protected function token(string $instanceId, string $secretKey): string
    {
        $encode = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $header = $encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $encode(json_encode([
            'iss' => 'https://'.$instanceId.'.pushnotifications.pusher.com',
            'exp' => time() + 300,
            'n' => bin2hex(random_bytes(16)),
        ], JSON_THROW_ON_ERROR));
        $unsigned = $header.'.'.$claims;

        return $unsigned.'.'.$encode(hash_hmac('sha256', $unsigned, $secretKey, true));
    }
}
