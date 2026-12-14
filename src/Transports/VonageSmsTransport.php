<?php

namespace Bytezoro\Notify\Transports;

use Bytezoro\Notify\Contracts\ProviderTransport;
use Bytezoro\Notify\Transports\Concerns\InteractsWithProviderHttp;
use RuntimeException;

class VonageSmsTransport implements ProviderTransport
{
    use InteractsWithProviderHttp;

    public function sendWithCredentials(mixed $recipient, array $payload, array $credentials): void
    {
        $this->requireCredentials($credentials, ['api_key', 'api_secret', 'from'], 'Vonage');

        $this->eachRecipient($recipient, function ($phoneNumber) use ($credentials, $payload): void {
            $response = $this->http()->post('https://rest.nexmo.com/sms/json', [
                'api_key' => $credentials['api_key'],
                'api_secret' => $credentials['api_secret'],
                'from' => $credentials['from'],
                'to' => (string) $phoneNumber,
                'text' => (string) ($payload['body'] ?? ''),
            ])->throw();

            foreach ($response->json('messages', []) as $message) {
                if ((string) ($message['status'] ?? '0') !== '0') {
                    throw new RuntimeException('Vonage rejected an SMS message (status '.$message['status'].').');
                }
            }
        });
    }
}
