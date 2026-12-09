<?php

namespace Bytezoro\Notify\Contracts;

interface ChannelTransport
{
    /**
     * Deliver a notification payload to one or more recipients.
     *
     * @param  mixed  $recipient
     * @param  array<string, mixed>  $payload
     */
    public function send(mixed $recipient, array $payload): void;
}
