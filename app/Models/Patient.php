<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Patient extends Model
{
    protected $table = 'patients';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'active', 'timezone' => 'Europe/Rome'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'guardians' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn ($p) => $p->public_id ??= (string) \Illuminate\Support\Str::ulid());
    }

    public function getRouteKeyName(): string { return 'public_id'; }
    public function profile() { return $this->hasOne(PatientProfile::class); }
    public function therapies() { return $this->hasMany(Therapy::class); }
    public function pathways() { return $this->hasMany(Pathway::class); }
    public function visits() { return $this->hasMany(Visit::class); }
    public function prescriptions() { return $this->hasMany(Prescription::class); }
    public function labReports() { return $this->hasMany(LabReport::class); }
    public function account() { return $this->hasOne(PatientAccount::class); }
    public function owner() { return $this->belongsTo(User::class, 'owner_id'); }
    public function getFullNameAttribute(): string { return $this->last_name.' '.$this->first_name; }}
