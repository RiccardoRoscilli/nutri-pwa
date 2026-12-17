<?php

namespace App\Support;

use App\Models\User;

/** Dati dello studio di una professionista: quelli compilati nell'app, altrimenti i valori di config/studio.php. */
class Studio
{
    public const FIELDS = ['titolare', 'citta', 'via', 'civico', 'finalita', 'tessera_sanitaria'];

    public static function for(?User $user): array
    {
        $saved = $user?->studio ?? [];
        $out = [];
        foreach (self::FIELDS as $f) {
            $out[$f] = array_key_exists($f, $saved) && $saved[$f] !== null && $saved[$f] !== '' ? $saved[$f] : config("studio.$f");
        }
        $out['tessera_sanitaria'] = (bool) $out['tessera_sanitaria'];

        return $out;
    }
}
