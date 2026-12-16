<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PatientProfile extends Model
{
    protected $table = 'patient_profiles';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'height_cm' => 'decimal:1',
        ];
    }
}
