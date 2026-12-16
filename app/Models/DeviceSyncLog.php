<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceSyncLog extends Model
{
    protected $table = 'device_sync_logs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public $timestamps = false;
}
