<?php

namespace Bytezoro\Notify;

use Illuminate\Contracts\Queue\ShouldQueue;

class QueuedNotificationMessage extends NotificationMessage implements ShouldQueue
{
}
