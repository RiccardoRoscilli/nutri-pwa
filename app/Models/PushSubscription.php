<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PushSubscription extends Model
{
    protected $table = 'push_subscriptions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'endpoint' => 'encrypted',
            'keys' => 'encrypted',
            'revoked_at' => 'datetime',
        ];
    }
}
