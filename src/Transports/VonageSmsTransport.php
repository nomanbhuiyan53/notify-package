<?php

namespace Bytezoro\Notify\Transports;

use Bytezoro\Notify\Contracts\ProviderTransport;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class VonageSmsTransport implements ProviderTransport
{
    public function sendWithCredentials(mixed $recipient, array $payload, array $credentials): void
    {
        foreach (['api_key', 'api_secret', 'from'] as $key) {
            if (! isset($credentials[$key]) || $credentials[$key] === '') {
                throw new InvalidArgumentException("The Vonage provider requires [{$key}].");
            }
        }

        foreach ((array) $recipient as $phoneNumber) {
            $response = Http::post('https://rest.nexmo.com/sms/json', [
                'api_key' => $credentials['api_key'],
                'api_secret' => $credentials['api_secret'],
                'from' => $credentials['from'],
                'to' => $phoneNumber,
                'text' => $payload['body'] ?? '',
            ])->throw();

            foreach ($response->json('messages', []) as $message) {
                if ((string) ($message['status'] ?? '0') !== '0') {
                    throw new RuntimeException('Vonage rejected an SMS message (status '.$message['status'].').');
                }
            }
        }
    }
}
