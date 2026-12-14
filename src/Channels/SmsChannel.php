<?php

namespace Bytezoro\Notify\Channels;

use Bytezoro\Notify\Channels\Concerns\DispatchesTransport;
use Bytezoro\Notify\Services\ProviderSettings;
use Illuminate\Notifications\Notification;

class SmsChannel
{
    use DispatchesTransport;

    public function __construct(protected ProviderSettings $settings)
    {
    }

    public function send(mixed $notifiable, Notification $notification): void
    {
        $recipient = $this->normalizeRecipient(
            $notifiable->routeNotificationFor('sms', $notification),
            'an SMS',
        );

        $this->dispatchToTransport('sms', $recipient, $this->resolvePayload($notifiable, $notification));
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolvePayload(mixed $notifiable, Notification $notification): array
    {
        if (method_exists($notification, 'toSms')) {
            $sms = $notification->toSms($notifiable);

            if (is_string($sms)) {
                return [
                    'body' => $sms,
                    'data' => [],
                ];
            }

            if (is_array($sms)) {
                return [
                    'body' => (string) ($sms['body'] ?? $sms['message'] ?? $sms['title'] ?? ''),
                    'data' => is_array($sms['data'] ?? null) ? $sms['data'] : [],
                ];
            }
        }

        $message = method_exists($notification, 'toArray')
            ? $notification->toArray($notifiable)
            : [];

        return [
            'body' => (string) ($message['body'] ?? $message['title'] ?? ''),
            'data' => is_array($message['data'] ?? null) ? $message['data'] : [],
        ];
    }
}
