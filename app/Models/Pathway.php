<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pathway extends Model
{
    protected $table = 'pathways';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'started_on' => 'date',
            'ended_on' => 'date',
        ];
    }

    public function periods() { return $this->hasMany(Period::class); }
    public function visits() { return $this->hasMany(Visit::class); }
}
