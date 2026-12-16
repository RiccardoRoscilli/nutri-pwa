<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoalAssignment extends Model
{
    protected $table = 'goal_assignments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }
}
