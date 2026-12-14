<?php

namespace Bytezoro\Notify\Transports;

use Bytezoro\Notify\Contracts\ProviderTransport;
use Bytezoro\Notify\Transports\Concerns\InteractsWithProviderHttp;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;

class FcmPushTransport implements ProviderTransport
{
    use InteractsWithProviderHttp;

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

        $accessToken = $this->cachedAccessToken($serviceAccount);
        $data = $this->stringifyMap($payload['data'] ?? []);
        $url = $payload['url'] ?? null;

        if (is_string($url) && $url !== '' && ! array_key_exists('url', $data)) {
            $data['url'] = $url;
        }

        $message = [
            'notification' => [
                'title' => (string) ($payload['title'] ?? ''),
                'body' => (string) ($payload['body'] ?? ''),
            ],
        ];

        // FCM HTTP v1 rejects an empty PHP array [] serialized as a JSON list instead of a map.
        if ($data !== []) {
            $message['data'] = $data;
        }

        if (is_string($url) && str_starts_with($url, 'https://')) {
            $message['webpush'] = [
                'fcm_options' => ['link' => $url],
            ];
        }

        $endpoint = sprintf(
            'https://fcm.googleapis.com/v1/projects/%s/messages:send',
            rawurlencode($serviceAccount['project_id']),
        );

        $this->eachRecipient($recipient, function ($deviceToken) use ($accessToken, $endpoint, $message): void {
            $payloadMessage = $message;
            $payloadMessage['token'] = (string) $deviceToken;

            $this->http()
                ->withToken($accessToken)
                ->post($endpoint, ['message' => $payloadMessage])
                ->throw();
        });
    }

    protected function cachedAccessToken(array $serviceAccount): string
    {
        $cacheKey = 'bytezoro_notify:fcm_token:'.sha1(
            $serviceAccount['project_id'].'|'.$serviceAccount['client_email'],
        );

        return Cache::remember($cacheKey, now()->addMinutes(50), fn (): string => $this->accessToken($serviceAccount));
    }

    protected function accessToken(array $serviceAccount): string
    {
        $now = time();
        $tokenUri = $serviceAccount['token_uri'] ?? 'https://oauth2.googleapis.com/token';
        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $this->base64Url(json_encode([
            'iss' => $serviceAccount['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));
        $unsignedToken = $header.'.'.$claims;
        $privateKeyPem = str_contains($serviceAccount['private_key'], "\n")
            ? $serviceAccount['private_key']
            : str_replace('\n', "\n", $serviceAccount['private_key']);
        $privateKey = openssl_pkey_get_private($privateKeyPem);

        if ($privateKey === false || ! openssl_sign($unsignedToken, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Unable to sign the FCM service account assertion.');
        }

        $response = $this->http()->asForm()->post(
            $tokenUri,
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
