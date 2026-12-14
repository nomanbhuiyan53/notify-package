<?php

namespace Bytezoro\Notify\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static void send(mixed $notifiables, mixed $notification)
 * @method static void sendNow(mixed $notifiables, mixed $notification, array<int, string>|null $channels = null)
 * @method static void queue(mixed $notifiables, \Bytezoro\Notify\NotificationMessage $notification, string|null $connection = null, string|null $queue = null)
 */
class Notify extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Bytezoro\Notify\NotificationManager::class;
    }
}
