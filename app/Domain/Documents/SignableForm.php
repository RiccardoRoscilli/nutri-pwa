<?php

namespace App\Domain\Documents;

use App\Models\DocumentVersion;
use App\Models\Patient;
use App\Support\Studio;
use Illuminate\Support\Carbon;

/** Dati comuni ai documenti da firmare: paziente, genitori o tutori dei minori, studio della professionista. */
class SignableForm
{
    public static function base(Patient $patient, string $kind): array
    {
        $studio = Studio::for($patient->owner);
        $owner = $patient->owner?->name;
        $titolare = $studio['titolare'] ?: ($owner ? 'la '.$owner : null);

        return [
            'patient' => $patient,
            'version' => DocumentVersion::where('kind', $kind)->orderByDesc('published_at')->orderByDesc('id')->first(),
            'studio' => $studio,
            'titolare' => $titolare,
            // Senza articolo, per l'intestazione ("Professionista: Dott.ssa ...").
            'professionista' => $titolare ? preg_replace('/^(la|il|lo|l\')\s*/iu', '', $titolare) : null,
            'minor' => $patient->birth_date && $patient->birth_date->age < 18,
            'guardians' => collect($patient->guardians ?? [])->filter(fn ($g) => filled($g['name'] ?? null))->values()
                ->map(fn ($g) => $g + ['birth_date_it' => filled($g['birth_date'] ?? null) ? Carbon::parse($g['birth_date'])->format('d/m/Y') : null])->all(),
            'today' => now()->timezone('Europe/Rome')->format('d/m/Y'),
        ];
    }

    /** Dati mancanti comuni: nel PDF restano righe da compilare a mano. */
    public static function missing(Patient $patient, array $d): array
    {
        return array_values(array_filter([
            ! $patient->birth_place ? 'luogo di nascita del paziente (scheda Profilo)' : null,
            ! $patient->birth_date ? 'data di nascita del paziente (scheda Profilo)' : null,
            ! $d['titolare'] ? 'titolare del trattamento (Altro → Dati dello studio)' : null,
            ! $d['studio']['citta'] || ! $d['studio']['via'] ? 'indirizzo dello studio (Altro → Dati dello studio)' : null,
            $d['minor'] && ! $d['guardians'] ? 'genitori o tutori del minore (scheda Profilo)' : null,
        ]));
    }
}
