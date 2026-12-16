<?php

namespace App\Http\Controllers\Pro;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class LabController extends Controller
{
    /** Referto e risultati: valori mancanti restano null, unità originali conservate. */
    public function store(Request $request, Patient $patient)
    {
        Gate::authorize('manage-patient', $patient);
        $data = $request->validate([
            'collected_on' => 'required|date|before_or_equal:today',
            'laboratory' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
            'results' => 'required|array|min:1',
            'results.*.lab_test_id' => 'required|exists:lab_tests,id',
            'results.*.value' => 'nullable|string|max:100',
            'results.*.unit' => 'nullable|string|max:30',
            'results.*.reference_range' => 'nullable|string|max:100',
        ]);

        DB::transaction(function () use ($data, $patient, $request) {
            $report = $patient->labReports()->create([
                'collected_on' => $data['collected_on'], 'laboratory' => $data['laboratory'] ?? null,
                'notes' => $data['notes'] ?? null, 'author_id' => $request->user()->id,
            ]);
            foreach ($data['results'] as $r) {
                $raw = trim((string) ($r['value'] ?? ''));
                if ($raw === '') {
                    continue; // valore assente: non diventa zero
                }
                $num = str_replace(',', '.', $raw);
                $report->results()->create([
                    'lab_test_id' => $r['lab_test_id'],
                    'value_numeric' => is_numeric($num) ? $num : null,
                    'value_text' => is_numeric($num) ? null : $raw,
                    'unit' => $r['unit'] ?? null,
                    'reference_range' => $r['reference_range'] ?? null,
                ]);
            }
            Audit::log('lab_report.created', $report);
        });

        return redirect()->route('patients.show', [$patient, 'tab' => 'esami'])->with('success', 'Referto salvato.');
    }
}
