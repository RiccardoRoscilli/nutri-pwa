<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PeriodEvent extends Model
{
    protected $table = 'period_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    public function period() { return $this->belongsTo(Period::class); }
}
