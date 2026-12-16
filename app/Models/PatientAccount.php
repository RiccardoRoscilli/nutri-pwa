<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PatientAccount extends Model
{
    protected $table = 'patient_accounts';

    protected $guarded = ['id'];

    public function patient() { return $this->belongsTo(Patient::class); }
    public function user() { return $this->belongsTo(User::class); }
}
