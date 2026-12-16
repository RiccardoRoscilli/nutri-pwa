<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Prescription extends Model
{
    protected $table = 'prescriptions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'snapshot_json' => 'array',
            'starts_on' => 'date',
            'issued_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn ($p) => $p->public_id ??= (string) \Illuminate\Support\Str::ulid());
    }

    public function menuVersion() { return $this->belongsTo(MenuVersion::class); }
    public function patient() { return $this->belongsTo(Patient::class); }
    public function meals() { return $this->hasMany(PrescribedMeal::class); }}
