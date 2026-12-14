<?php

namespace Bytezoro\Notify\Transports;

use Bytezoro\Notify\Contracts\ProviderTransport;
use Bytezoro\Notify\Transports\Concerns\InteractsWithProviderHttp;
use RuntimeException;

class SslWirelessSmsTransport implements ProviderTransport
{
    use InteractsWithProviderHttp;

    public function sendWithCredentials(mixed $recipient, array $payload, array $credentials): void
    {
        $this->requireCredentials($credentials, ['api_token', 'sid'], 'SSL Wireless');

        $endpoint = ! empty($credentials['endpoint'])
            ? (string) $credentials['endpoint']
            : 'https://smsplus.sslwireless.com/api/v3/send-sms';

        $this->eachRecipient($recipient, function ($phoneNumber) use ($credentials, $endpoint, $payload): void {
            $requestPayload = [
                'api_token' => $credentials['api_token'],
                'sid' => $credentials['sid'],
                'msisdn' => (string) $phoneNumber,
                'sms' => (string) ($payload['body'] ?? ''),
                'csms_id' => (string) str()->uuid(),
            ];

            if (! empty($credentials['sender_id'])) {
                $requestPayload['sender_id'] = (string) $credentials['sender_id'];
            }

            $response = $this->http()->post($endpoint, $requestPayload)->throw();
            $data = $response->json();

            if (is_array($data)) {
                $status = strtoupper((string) ($data['status'] ?? ''));
                $statusCode = $data['status_code'] ?? null;

                if ($status === 'FAILED' || ($statusCode !== null && (int) $statusCode !== 200)) {
                    throw new RuntimeException(
                        'SSL Wireless rejected an SMS message: '.($data['error_message'] ?? $data['status_message'] ?? "status_code {$statusCode}"),
                    );
                }
            }
        });
    }
}
