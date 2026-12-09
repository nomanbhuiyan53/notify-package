<?php

namespace Bytezoro\Notify\Transports;

use Bytezoro\Notify\Contracts\ProviderTransport;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class TwilioSmsTransport implements ProviderTransport
{
    public function sendWithCredentials(mixed $recipient, array $payload, array $credentials): void
    {
        $this->requireCredentials($credentials, ['account_sid', 'auth_token', 'from']);

        foreach ((array) $recipient as $phoneNumber) {
            Http::asForm()
                ->withBasicAuth($credentials['account_sid'], $credentials['auth_token'])
                ->post(sprintf(
                    'https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json',
                    rawurlencode($credentials['account_sid']),
                ), [
                    'To' => $phoneNumber,
                    'From' => $credentials['from'],
                    'Body' => $payload['body'] ?? '',
                ])
                ->throw();
        }
    }

    protected function requireCredentials(array $credentials, array $keys): void
    {
        foreach ($keys as $key) {
            if (! isset($credentials[$key]) || $credentials[$key] === '') {
                throw new InvalidArgumentException("The Twilio provider requires [{$key}].");
            }
        }
    }
}
