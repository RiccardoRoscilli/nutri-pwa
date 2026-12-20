<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token', 'mfa_secret'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_PROFESSIONAL = 'professional';

    public const ROLE_PATIENT = 'patient';

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'mfa_secret' => 'encrypted',
            'mfa_enabled_at' => 'datetime',
            'studio' => 'array',
        ];
    }

    public function isProfessional(): bool
    {
        return $this->role === self::ROLE_PROFESSIONAL;
    }

    public function isPatient(): bool
    {
        return $this->role === self::ROLE_PATIENT;
    }

    public function patientAccount()
    {
        return $this->hasOne(PatientAccount::class);
    }

    /** Paziente associato all'utente autenticato (solo ruolo paziente, account attivo). */
    public function linkedPatient(): ?Patient
    {
        $account = $this->patientAccount()->where('status', 'active')->first();

        return $account?->patient;
    }
}
