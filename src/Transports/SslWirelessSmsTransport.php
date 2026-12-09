<?php

namespace Bytezoro\Notify\Transports;

use Bytezoro\Notify\Contracts\ProviderTransport;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class SslWirelessSmsTransport implements ProviderTransport
{
    public function sendWithCredentials(mixed $recipient, array $payload, array $credentials): void
    {
        foreach (['api_token', 'sid'] as $key) {
            if (! isset($credentials[$key]) || $credentials[$key] === '') {
                throw new InvalidArgumentException("The SSL Wireless provider requires [{$key}].");
            }
        }

        $endpoint = $credentials['endpoint'] ?? 'https://smsplus.sslwireless.com/api/v3/send-sms';

        foreach ((array) $recipient as $phoneNumber) {
            Http::post($endpoint, [
                'api_token' => $credentials['api_token'],
                'sid' => $credentials['sid'],
                'msisdn' => $phoneNumber,
                'sms' => $payload['body'] ?? '',
                'csms_id' => (string) str()->uuid(),
            ])->throw();
        }
    }
}
