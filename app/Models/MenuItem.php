<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MenuItem extends Model
{
    protected $table = 'menu_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
        ];
    }

    public function food() { return $this->belongsTo(Food::class); }
    public function alternatives() { return $this->hasMany(MenuItemAlternative::class)->orderBy('position'); }
}
