<?php

namespace App\Domain\Documents;

use App\Models\Patient;

/** Informativa privacy da firmare (modello FNOB fornito dalla cliente, art. 13 GDPR). */
class PrivacyForm
{
    public static function data(Patient $patient): array
    {
        return SignableForm::base($patient, 'privacy');
    }

    public static function missing(Patient $patient): array
    {
        return SignableForm::missing($patient, self::data($patient));
    }

    public static function filename(Patient $patient): string
    {
        return 'Informativa privacy - '.$patient->last_name.' '.$patient->first_name.'.pdf';
    }
}
