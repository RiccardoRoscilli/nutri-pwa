<?php

namespace App\Http\Controllers\Pro;

use App\Domain\Audit\Audit;
use App\Domain\Nutrition\MealKeys;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\Prescription;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Menu consegnato esportato in PDF (A4, dompdf), generato dallo snapshot immutabile della prescrizione. */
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
        Audit::log('prescription.exported', $p);
        $data = self::data($p);
        $name = 'Menu '.$data['snap']['menu']['code'].' - '.$p->patient->last_name.' '.$p->patient->first_name.' - '.$p->starts_on->format('d-m-Y').'.pdf';

        return Pdf::loadView('print.prescription', $data)->setPaper('a4')->download($name)
            ->withHeaders(['Cache-Control' => 'no-store, private']);
    }

    /** Dati del modello PDF, ricavati dallo snapshot. */
    public static function data(Prescription $p): array
    {
        $snap = $p->snapshot_json;
        $days = [];
        foreach ($snap['meals'] as $day => $meals) {
            uksort($meals, fn ($a, $b) => MealKeys::order($a) <=> MealKeys::order($b));
            $days[$day] = collect($meals)->mapWithKeys(fn ($items, $k) => [MealKeys::label($k) => $items])->all();
        }
        ksort($days);

        return [
            'p' => $p, 'snap' => $snap, 'days' => $days, 'patient' => $p->patient,
            'installUrl' => route('install'),
            'installQr' => self::qr(route('install')),
        ];
    }

    /** QR code PNG (data URI) generato in locale, senza servizi esterni. */
    private static function qr(string $url): string
    {
        return (new QRCode(new QROptions(['outputInterface' => QRGdImagePNG::class, 'outputBase64' => true, 'addQuietzone' => true, 'scale' => 6])))->render($url);
    }
}
