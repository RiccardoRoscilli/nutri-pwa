<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Period extends Model
{
    protected $table = 'periods';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open', 'comparison_status' => 'pending'];

    public function events() { return $this->hasMany(PeriodEvent::class)->orderBy('starts_on'); }
    public function startVisit() { return $this->belongsTo(Visit::class, 'start_visit_id'); }
    public function endVisit() { return $this->belongsTo(Visit::class, 'end_visit_id'); }
    public function prescription() { return $this->belongsTo(Prescription::class); }
    public function pathway() { return $this->belongsTo(Pathway::class); }
}
