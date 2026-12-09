<?php

namespace Bytezoro\Notify\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static void send(mixed $notifiables, \Bytezoro\Notify\NotificationMessage $notification)
 */
class Notify extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Bytezoro\Notify\NotificationManager::class;
    }
}
