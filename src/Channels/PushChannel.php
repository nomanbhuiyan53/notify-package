<?php

namespace Bytezoro\Notify\Channels;

use Bytezoro\Notify\Channels\Concerns\DispatchesTransport;
use Bytezoro\Notify\Services\ProviderSettings;
use Illuminate\Notifications\Notification;

class PushChannel
{
    use DispatchesTransport;

    public function __construct(protected ProviderSettings $settings)
    {
    }

    public function send(mixed $notifiable, Notification $notification): void
    {
        $recipient = $this->normalizeRecipient(
            $notifiable->routeNotificationFor('push', $notification),
            'a push',
        );

        $this->dispatchToTransport('push', $recipient, $this->resolvePayload($notifiable, $notification));
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolvePayload(mixed $notifiable, Notification $notification): array
    {
        if (method_exists($notification, 'toPush')) {
            $push = $notification->toPush($notifiable);

            if (is_array($push)) {
                return $push;
            }
        }

        return method_exists($notification, 'toArray')
            ? $notification->toArray($notifiable)
            : [];
    }
}
