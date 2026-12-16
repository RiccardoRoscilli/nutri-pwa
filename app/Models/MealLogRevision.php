<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MealLogRevision extends Model
{
    protected $table = 'meal_log_revisions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'recorded_at' => 'datetime',
        ];
    }

    public $timestamps = false;
}
