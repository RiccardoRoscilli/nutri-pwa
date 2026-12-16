<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PatientInvitation extends Model
{
    protected $table = 'patient_invitations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function patient() { return $this->belongsTo(Patient::class); }
}
