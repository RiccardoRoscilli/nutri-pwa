<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BodyMeasurement extends Model
{
    protected $table = 'body_measurements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'measured_at' => 'datetime',
            'local_date' => 'date',
            'weight_kg' => 'decimal:2',
        ];
    }
}
