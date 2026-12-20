<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Quota giornaliera di un menu: alimento da distribuire nella giornata entro un limite massimo. */
class MenuDailyAllowance extends Model
{
    protected $table = 'menu_daily_allowances';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'portions' => 'decimal:2',
            'meal_keys' => 'array',
        ];
    }

    public function food() { return $this->belongsTo(Food::class); }
}
