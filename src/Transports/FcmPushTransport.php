<?php

namespace Bytezoro\Notify\Transports;

use Bytezoro\Notify\Contracts\ProviderTransport;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class FcmPushTransport implements ProviderTransport
{
    public function sendWithCredentials(mixed $recipient, array $payload, array $credentials): void
    {
        $serviceAccount = $credentials['service_account'] ?? null;

        if (is_string($serviceAccount)) {
            $serviceAccount = json_decode($serviceAccount, true, flags: JSON_THROW_ON_ERROR);
        }

        if (! is_array($serviceAccount)
            || empty($serviceAccount['project_id'])
            || empty($serviceAccount['client_email'])
            || empty($serviceAccount['private_key'])) {
            throw new InvalidArgumentException('FCM requires a service account JSON with project_id, client_email, and private_key.');
        }

        $accessToken = $this->accessToken($serviceAccount);
        $message = [
            'notification' => [
                'title' => $payload['title'] ?? '',
                'body' => $payload['body'] ?? '',
            ],
            'data' => array_map(
                static fn ($value): string => is_scalar($value)
                    ? (string) $value
                    : json_encode($value, JSON_THROW_ON_ERROR),
                $payload['data'] ?? [],
            ),
        ];

        foreach ((array) $recipient as $deviceToken) {
            $message['token'] = $deviceToken;
            Http::withToken($accessToken)
                ->post(sprintf(
                    'https://fcm.googleapis.com/v1/projects/%s/messages:send',
                    rawurlencode($serviceAccount['project_id']),
                ), ['message' => $message])
                ->throw();
        }
    }

    protected function accessToken(array $serviceAccount): string
    {
        $now = time();
        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $this->base64Url(json_encode([
            'iss' => $serviceAccount['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => $serviceAccount['token_uri'] ?? 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));
        $unsignedToken = $header.'.'.$claims;
        $privateKey = openssl_pkey_get_private($serviceAccount['private_key']);

        if ($privateKey === false || ! openssl_sign($unsignedToken, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Unable to sign the FCM service account assertion.');
        }

        $response = Http::asForm()->post(
            $serviceAccount['token_uri'] ?? 'https://oauth2.googleapis.com/token',
            [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsignedToken.'.'.$this->base64Url($signature),
            ],
        )->throw();

        $token = $response->json('access_token');

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Google OAuth did not return an FCM access token.');
        }

        return $token;
    }

    protected function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
