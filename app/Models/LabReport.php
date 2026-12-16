<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LabReport extends Model
{
    protected $table = 'lab_reports';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'collected_on' => 'date',
        ];
    }

    public function results() { return $this->hasMany(LabResult::class); }
}
