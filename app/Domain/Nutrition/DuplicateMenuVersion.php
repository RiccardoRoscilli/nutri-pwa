<?php

namespace App\Domain\Nutrition;

use App\Domain\Audit\Audit;
use App\Models\Menu;
use App\Models\MenuVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Crea una nuova bozza copiando una versione esistente (dello stesso menu o di un altro). */
class DuplicateMenuVersion
{
    public function __invoke(MenuVersion $source, Menu $target, User $author): MenuVersion
    {
        return DB::transaction(function () use ($source, $target, $author) {
            $next = (int) MenuVersion::where('menu_id', $target->id)->max('version') + 1;
            $copy = MenuVersion::create([
                'menu_id' => $target->id,
                'version' => $next,
                'status' => 'draft',
                'days' => $source->days,
                'notes' => $source->notes,
                'author_id' => $author->id,
            ]);
            foreach ($source->items as $item) {
                $copy->items()->create($item->only(['day', 'meal_key', 'position', 'food_id', 'quantity', 'unit', 'quantity_mode', 'note']));
            }
            Audit::log('menu_version.duplicated', $copy, ['from' => $source->id]);

            return $copy;
        });
    }
}
