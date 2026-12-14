<?php

namespace Bytezoro\Notify;

use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

class NotificationManager
{
    public function __construct(protected Dispatcher $dispatcher)
    {
    }

    public function send(mixed $notifiables, mixed $notification): void
    {
        if (
            $notification instanceof NotificationMessage
            && ! $notification instanceof ShouldQueue
            && config('notifications.queue.enabled', false)
        ) {
            $notification = $notification->queued();
        }

        $this->dispatcher->send($notifiables, $notification);
    }

    /**
     * @param  array<int, string>|null  $channels
     */
    public function sendNow(mixed $notifiables, mixed $notification, ?array $channels = null): void
    {
        $this->dispatcher->sendNow($notifiables, $notification, $channels);
    }

    public function queue(mixed $notifiables, NotificationMessage $notification, ?string $connection = null, ?string $queue = null): void
    {
        $queued = $notification instanceof ShouldQueue
            ? $notification
            : $notification->queued($connection, $queue);

        $this->dispatcher->send($notifiables, $queued);
    }
}
