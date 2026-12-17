<?php

namespace App\Domain\Documents;

use App\Models\DocumentVersion;
use App\Models\Patient;
use App\Support\Studio;
use Illuminate\Support\Carbon;

/**
 * Dati per l'informativa privacy da firmare (modello della cliente, art. 13 GDPR):
 * paziente, eventuali genitori o tutori dei minori, studio della professionista.
 */
class PrivacyForm
{
    public static function data(Patient $patient): array
    {
        $studio = Studio::for($patient->owner);
        $owner = $patient->owner?->name;
        $minor = $patient->birth_date && $patient->birth_date->age < 18;
        $guardians = collect($patient->guardians ?? [])->filter(fn ($g) => filled($g['name'] ?? null))->values()
            ->map(fn ($g) => $g + ['birth_date_it' => filled($g['birth_date'] ?? null) ? Carbon::parse($g['birth_date'])->format('d/m/Y') : null])->all();

        return [
            'patient' => $patient,
            'version' => DocumentVersion::where('kind', 'privacy')->orderByDesc('published_at')->orderByDesc('id')->first(),
            'studio' => $studio,
            'titolare' => $studio['titolare'] ?: ($owner ? 'la '.$owner : null),
            'minor' => $minor,
            'guardians' => $guardians,
            'today' => now()->timezone('Europe/Rome')->format('d/m/Y'),
        ];
    }

    /** Dati che mancano: nel PDF restano righe da compilare a mano. */
    public static function missing(Patient $patient): array
    {
        $d = self::data($patient);

        return array_values(array_filter([
            ! $patient->birth_place ? 'luogo di nascita del paziente (scheda Profilo)' : null,
            ! $patient->birth_date ? 'data di nascita del paziente (scheda Profilo)' : null,
            ! $d['titolare'] ? 'titolare del trattamento (Altro → Dati dello studio)' : null,
            ! $d['studio']['citta'] || ! $d['studio']['via'] ? 'indirizzo dello studio (Altro → Dati dello studio)' : null,
            $d['minor'] && ! $d['guardians'] ? 'genitori o tutori del minore (scheda Profilo)' : null,
        ]));
    }

    public static function filename(Patient $patient): string
    {
        return 'Informativa privacy - '.$patient->last_name.' '.$patient->first_name.'.pdf';
    }
}
