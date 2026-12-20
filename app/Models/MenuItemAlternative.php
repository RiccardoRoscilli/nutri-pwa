<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Alternativa autorizzata di un alimento del menu (es. Pesce 150 g → Pollo 150 g). */
class MenuItemAlternative extends Model
{
    protected $table = 'menu_item_alternatives';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
        ];
    }

    public function food() { return $this->belongsTo(Food::class); }
    public function item() { return $this->belongsTo(MenuItem::class, 'menu_item_id'); }
}
