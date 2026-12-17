<?php

namespace App\Http\Controllers\Pro;

use App\Domain\Audit\Audit;
use App\Domain\Nutrition\MealKeys;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\Prescription;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Documento stampabile della prescrizione (Blade, A4). Generato dallo snapshot immutabile.
 * Motore PDF lato server da scegliere (vedi DECISIONI.md); per ora "Stampa → Salva come PDF".
 */
class PrescriptionController extends Controller
{
    public function print(Request $request, string $publicId)
    {
        $p = Prescription::where('public_id', $publicId)->firstOrFail();
        $user = $request->user();
        if ($user->isPatient()) {
            abort_unless($user->linkedPatient()?->id === $p->patient_id, 404);
        } else {
            Gate::authorize('manage-patient', Patient::findOrFail($p->patient_id));
        }
        Audit::log('prescription.printed', $p);

        $snap = $p->snapshot_json;
        $days = [];
        foreach ($snap['meals'] as $day => $meals) {
            uksort($meals, fn ($a, $b) => MealKeys::order($a) <=> MealKeys::order($b));
            $days[$day] = collect($meals)->mapWithKeys(fn ($items, $k) => [MealKeys::label($k) => $items])->all();
        }
        ksort($days);

        return response()->view('print.prescription', [
            'p' => $p, 'snap' => $snap, 'days' => $days, 'patient' => $p->patient,
            'installUrl' => route('install'),
            'installQr' => self::qr(route('install')),
        ]);
    }

    /** QR code SVG (data URI) generato in locale, senza servizi esterni. */
    private static function qr(string $url): string
    {
        return (new QRCode(new QROptions(['outputInterface' => QRMarkupSVG::class, 'outputBase64' => true, 'addQuietzone' => true])))->render($url);
    }
}
