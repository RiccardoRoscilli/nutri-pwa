<?php

namespace App\Http\Controllers\Pro;

use App\Domain\Audit\Audit;
use App\Domain\Documents\ConsentForm;
use App\Domain\Documents\PrivacyForm;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Gate;

/**
 * Informativa privacy già compilata con i dati del paziente e dello studio, esportata in PDF (generato sul server).
 * Si stampa e si fa firmare; la copia firmata si carica poi nella scheda Documenti ("Registra la firma").
 */
class ConsentFormController extends Controller
{
    public function privacy(Patient $patient)
    {
        Gate::authorize('manage-patient', $patient);
        $data = PrivacyForm::data($patient);
        Audit::log('document.exported', $patient, ['kind' => 'privacy', 'version' => $data['version']?->version]);

        return Pdf::loadView('print.privacy', $data)->setPaper('a4')
            ->download(PrivacyForm::filename($patient))
            ->withHeaders(['Cache-Control' => 'no-store, private']);
    }

    /** Consenso informato alla consulenza nutrizionale: bozza finché la professionista non approva il testo. */
    public function consent(Patient $patient)
    {
        Gate::authorize('manage-patient', $patient);
        $data = ConsentForm::data($patient);
        Audit::log('document.exported', $patient, ['kind' => 'consenso', 'version' => $data['version']?->version, 'approved' => $data['approved']]);

        return Pdf::loadView('print.consenso', $data)->setPaper('a4')
            ->download(ConsentForm::filename($patient))
            ->withHeaders(['Cache-Control' => 'no-store, private']);
    }
}
