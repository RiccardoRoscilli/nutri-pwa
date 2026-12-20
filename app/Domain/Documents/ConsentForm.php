<?php

namespace App\Domain\Documents;

use App\Models\Patient;

/**
 * Consenso informato alla consulenza nutrizionale (L. 219/2017). L'Ordine non pubblica un modello ufficiale:
 * il testo è una bozza da far approvare alla professionista; finché non l'approva il PDF lo dichiara.
 */
class ConsentForm
{
    public static function data(Patient $patient): array
    {
        $d = SignableForm::base($patient, 'consenso');

        return $d + ['approved' => (bool) ($d['studio']['consenso_approvato'] ?? false)];
    }

    public static function missing(Patient $patient): array
    {
        $d = self::data($patient);

        return array_merge(SignableForm::missing($patient, $d),
            ! $d['studio']['albo'] ? ['iscrizione all\'Albo (Altro → Dati dello studio)'] : []);
    }

    public static function filename(Patient $patient): string
    {
        return 'Consenso informato - '.$patient->last_name.' '.$patient->first_name.'.pdf';
    }
}
