<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PatientEvent extends Model
{
    protected $table = 'patient_events';

    protected $guarded = ['id'];

    protected $attributes = ['review_status' => 'pending'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }
}
