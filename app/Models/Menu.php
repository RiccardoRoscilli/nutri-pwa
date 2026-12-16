<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Menu extends Model
{
    protected $table = 'menus';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'kind' => 'module', 'is_initial' => false];

    protected function casts(): array
    {
        return [
            'is_initial' => 'boolean',
        ];
    }

    public function versions() { return $this->hasMany(MenuVersion::class)->orderByDesc('version'); }
}
