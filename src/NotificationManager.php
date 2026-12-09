<?php

namespace Bytezoro\Notify;

use Illuminate\Contracts\Notifications\Dispatcher;

class NotificationManager
{
    public function __construct(protected Dispatcher $dispatcher)
    {
    }

    public function send(mixed $notifiables, NotificationMessage $notification): void
    {
        $this->dispatcher->send($notifiables, $notification);
    }
}
