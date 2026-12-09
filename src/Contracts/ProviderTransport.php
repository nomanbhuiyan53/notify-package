<?php

namespace Bytezoro\Notify\Contracts;

interface ProviderTransport
{
    /**
     * @param  mixed  $recipient
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $credentials
     */
    public function sendWithCredentials(mixed $recipient, array $payload, array $credentials): void;
}
