<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MealLog extends Model
{
    protected $table = 'meal_logs';

    protected $guarded = ['id'];

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return [
            'consumed_at' => 'datetime',
            'recorded_at' => 'datetime',
            'voided_at' => 'datetime',
            'choices' => 'array',
            'allowances' => 'array',
        ];
    }

    public function deviations() { return $this->hasMany(MealDeviation::class); }
    public function revisions() { return $this->hasMany(MealLogRevision::class); }
    public function meal() { return $this->belongsTo(PrescribedMeal::class, 'prescribed_meal_id'); }
}
