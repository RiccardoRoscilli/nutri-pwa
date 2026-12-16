<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LabResult extends Model
{
    protected $table = 'lab_results';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value_numeric' => 'decimal:4',
        ];
    }

    public function test() { return $this->belongsTo(LabTest::class, 'lab_test_id'); }
}
