<?php

namespace Bytezoro\Notify\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationProviderSetting extends Model
{
    protected $table = 'notification_provider_settings';

    protected $guarded = [];

    protected $casts = [
        'credentials' => 'encrypted:array',
        'enabled' => 'boolean',
    ];
}
