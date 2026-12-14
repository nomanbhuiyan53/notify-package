<?php

namespace Bytezoro\Notify\Transports;

use Bytezoro\Notify\Contracts\ProviderTransport;
use Bytezoro\Notify\Transports\Concerns\InteractsWithProviderHttp;

class TwilioSmsTransport implements ProviderTransport
{
    use InteractsWithProviderHttp;

    public function sendWithCredentials(mixed $recipient, array $payload, array $credentials): void
    {
        $this->requireCredentials($credentials, ['account_sid', 'auth_token', 'from'], 'Twilio');

        $endpoint = sprintf(
            'https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json',
            rawurlencode($credentials['account_sid']),
        );

        $this->eachRecipient($recipient, function ($phoneNumber) use ($credentials, $endpoint, $payload): void {
            $this->http()
                ->asForm()
                ->withBasicAuth($credentials['account_sid'], $credentials['auth_token'])
                ->post($endpoint, [
                    'To' => (string) $phoneNumber,
                    'From' => $credentials['from'],
                    'Body' => (string) ($payload['body'] ?? ''),
                ])
                ->throw();
        });
    }
}
