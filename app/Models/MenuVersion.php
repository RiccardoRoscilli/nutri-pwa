<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MenuVersion extends Model
{
    protected $table = 'menu_versions';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'days' => 7];

    protected function casts(): array
    {
        return [
            'valid_from' => 'date',
            'valid_to' => 'date',
            'published_at' => 'datetime',
        ];
    }

    public function menu() { return $this->belongsTo(Menu::class); }
    public function items() { return $this->hasMany(MenuItem::class)->orderBy('day')->orderBy('position'); }
    public function allowances() { return $this->hasMany(MenuDailyAllowance::class)->orderBy('position'); }
}
