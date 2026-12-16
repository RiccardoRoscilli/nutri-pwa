<?php

namespace App\Domain\Nutrition;

use App\Domain\Audit\Audit;
use App\Models\MenuVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublishMenuVersion
{
    public function __invoke(MenuVersion $version): MenuVersion
    {
        if ($version->status !== 'draft') {
            throw ValidationException::withMessages(['version' => 'Solo una bozza può essere pubblicata.']);
        }
        if ($version->items()->count() === 0) {
            throw ValidationException::withMessages(['version' => 'La versione non contiene alimenti.']);
        }

        return DB::transaction(function () use ($version) {
            // La versione pubblicata precedente viene archiviata: resta leggibile e
            // le prescrizioni già consegnate conservano il proprio snapshot.
            MenuVersion::where('menu_id', $version->menu_id)
                ->where('status', 'published')
                ->update(['status' => 'archived', 'valid_to' => now()->toDateString()]);

            $version->update(['status' => 'published', 'published_at' => now(), 'valid_from' => now()->toDateString()]);
            $version->menu->update(['status' => 'published']);
            Audit::log('menu_version.published', $version);

            return $version;
        });
    }
}
