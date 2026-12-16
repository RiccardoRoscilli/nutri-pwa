<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrescribedMeal extends Model
{
    protected $table = 'prescribed_meals';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'local_date' => 'date',
            'snapshot' => 'array',
            'cancelled_at' => 'datetime',
        ];
    }

    public function prescription() { return $this->belongsTo(Prescription::class); }
    public function log() { return $this->hasOne(MealLog::class)->whereNull('voided_at'); }
}
