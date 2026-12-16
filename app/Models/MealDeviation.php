<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MealDeviation extends Model
{
    protected $table = 'meal_deviations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
        ];
    }
}
