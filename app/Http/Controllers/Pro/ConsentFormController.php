<?php

namespace App\Http\Controllers\Pro;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\DocumentVersion;
use App\Models\Patient;
use Illuminate\Support\Facades\Gate;

/**
 * Informativa privacy (art. 13 GDPR) già compilata con i dati del paziente e dello studio, da stampare e firmare.
 * La copia firmata si carica poi nella scheda Documenti ("Registra la firma").
 */
class ConsentFormController extends Controller
{
    public function privacy(Patient $patient)
    {
        Gate::authorize('manage-patient', $patient);
        $version = DocumentVersion::where('kind', 'privacy')->orderByDesc('published_at')->orderByDesc('id')->first();
        Audit::log('document.printed', $patient, ['kind' => 'privacy', 'version' => $version?->version]);

        return response()->view('print.privacy', [
            'patient' => $patient,
            'version' => $version,
            'studio' => \App\Support\Studio::for($patient->owner),
            'owner' => $patient->owner?->name,
            'minor' => $patient->birth_date && $patient->birth_date->age < 18,
        ])->header('Cache-Control', 'no-store, private');
    }
}
