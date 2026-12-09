<?php

namespace Bytezoro\Notify\Channels;

use Bytezoro\Notify\Contracts\ChannelTransport;
use Bytezoro\Notify\Contracts\ProviderTransport;
use Bytezoro\Notify\NotificationMessage;
use Bytezoro\Notify\Services\ProviderSettings;
use InvalidArgumentException;
use RuntimeException;

class PushChannel
{
    public function __construct(protected ProviderSettings $settings)
    {
    }

    public function send(mixed $notifiable, NotificationMessage $notification): void
    {
        $recipient = $notifiable->routeNotificationFor('push', $notification);

        if ($recipient === null || $recipient === '') {
            throw new InvalidArgumentException('The notifiable does not have a push notification route.');
        }

        $this->transport($recipient, $notification->toArray($notifiable));
    }

    protected function transport(mixed $recipient, array $payload): void
    {
        $configuration = $this->settings->configurationForChannel('push');

        if ($configuration === null) {
            throw new RuntimeException('Configure a push provider in the notification settings panel or notifications config.');
        }

        $instance = app($configuration['transport']);

        if ($instance instanceof ProviderTransport) {
            $instance->sendWithCredentials($recipient, $payload, $configuration['credentials']);

            return;
        }

        if ($instance instanceof ChannelTransport && $configuration['provider'] === 'custom') {
            $instance->send($recipient, $payload);

            return;
        }

        if (! $instance instanceof ChannelTransport) {
            throw new RuntimeException(sprintf(
                'The push transport [%s] must implement [%s] or [%s].',
                $configuration['transport'],
                ProviderTransport::class,
                ChannelTransport::class,
            ));
        }
    }
}
