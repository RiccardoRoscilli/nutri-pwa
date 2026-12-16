<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HydrationLog extends Model
{
    protected $table = 'hydration_logs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'consumed_at' => 'datetime',
            'recorded_at' => 'datetime',
            'voided_at' => 'datetime',
            'local_date' => 'date',
        ];
    }
}
