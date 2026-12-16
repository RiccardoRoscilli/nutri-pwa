<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceConnection extends Model
{
    protected $table = 'device_connections';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'encrypted_tokens' => 'encrypted:array',
            'token_expires_at' => 'datetime',
            'last_success_at' => 'datetime',
        ];
    }

    protected $hidden = ['encrypted_tokens'];
}
