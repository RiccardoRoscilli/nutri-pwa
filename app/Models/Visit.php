<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Visit extends Model
{
    protected $table = 'visits';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'visited_at' => 'date',
            'weight_kg' => 'decimal:2',
            'height_cm' => 'decimal:1',
            'waist_cm' => 'decimal:1',
            'hip_cm' => 'decimal:1',
        ];
    }

    public function pathway() { return $this->belongsTo(Pathway::class); }
}
