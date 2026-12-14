<?php

namespace Bytezoro\Notify\Channels\Concerns;

use Bytezoro\Notify\Contracts\ChannelTransport;
use Bytezoro\Notify\Contracts\ProviderTransport;
use InvalidArgumentException;
use RuntimeException;

trait DispatchesTransport
{
    protected function normalizeRecipient(mixed $recipient, string $articleAndChannel): mixed
    {
        if (is_array($recipient)) {
            $recipient = array_values(array_filter(
                $recipient,
                static fn (mixed $value): bool => $value !== null && $value !== '',
            ));
        }

        if ($recipient === null || $recipient === '' || $recipient === []) {
            throw new InvalidArgumentException("The notifiable does not have {$articleAndChannel} notification route.");
        }

        return $recipient;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function dispatchToTransport(string $channel, mixed $recipient, array $payload): void
    {
        $configuration = $this->settings->configurationForChannel($channel);

        if ($configuration === null) {
            throw new RuntimeException("Configure {$this->articleFor($channel)} provider in the notification settings panel or notifications config.");
        }

        $instance = app($configuration['transport']);

        if ($instance instanceof ProviderTransport) {
            $instance->sendWithCredentials($recipient, $payload, $configuration['credentials']);

            return;
        }

        if ($instance instanceof ChannelTransport) {
            $instance->send($recipient, $payload);

            return;
        }

        throw new RuntimeException(sprintf(
            'The %s transport [%s] must implement [%s] or [%s].',
            $channel === 'sms' ? 'SMS' : $channel,
            $configuration['transport'],
            ProviderTransport::class,
            ChannelTransport::class,
        ));
    }

    private function articleFor(string $channel): string
    {
        return $channel === 'sms' ? 'an SMS' : "a {$channel}";
    }
}
