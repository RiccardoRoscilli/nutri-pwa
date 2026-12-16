<?php

namespace App\Http\Controllers\Pro;

use App\Domain\Audit\Audit;
use App\Domain\FollowUp\RegisterVisit;
use App\Http\Controllers\Controller;
use App\Models\MenuItem;
use App\Models\Patient;
use App\Models\Period;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class VisitController extends Controller
{
    public function store(Request $request, Patient $patient, RegisterVisit $register)
    {
        Gate::authorize('manage-patient', $patient);
        $data = $request->validate([
            'visited_at' => 'required|date|before_or_equal:today',
            'weight_kg' => ['required', 'regex:/^\d{2,3}([.,]\d{1,2})?$/'],
            'waist_cm' => ['nullable', 'regex:/^\d{2,3}([.,]\d)?$/'],
            'hip_cm' => ['nullable', 'regex:/^\d{2,3}([.,]\d)?$/'],
            'notes' => 'nullable|string|max:5000',
            'events' => 'array|max:20',
            'events.*.kind' => 'required|in:pl,gita,altro',
            'events.*.starts_on' => 'required|date',
            'events.*.ends_on' => 'nullable|date|after_or_equal:events.*.starts_on',
            'events.*.note' => 'nullable|string|max:1000',
            'next' => 'nullable|array',
            'next.kind' => 'required_with:next|in:module,off_program,subsequent',
            'next.module_number' => 'nullable|integer|between:1,6',
            'next.menu_version_id' => ['nullable', 'integer', Rule::exists('menu_versions', 'id')->where('status', 'published')],
            'next.planned_days' => 'nullable|integer|between:1,31',
            'next.starts_on' => 'nullable|date|after_or_equal:visited_at',
            'next.instructions' => 'nullable|string|max:5000',
            'next.overrides' => 'array',
            'next.overrides.*.menu_item_id' => 'required|integer',
            'next.overrides.*.quantity' => ['nullable', 'regex:/^\d{1,5}([.,]\d{1,2})?$/'],
            'next.overrides.*.note' => 'nullable|string|max:500',
            'idempotency_key' => 'required|string|max:64',
        ]);

        $data['weight_kg'] = str_replace(',', '.', $data['weight_kg']);
        foreach (['waist_cm', 'hip_cm'] as $k) {
            if (! empty($data[$k])) {
                $data[$k] = str_replace(',', '.', $data[$k]);
            }
        }
        if (! empty($data['next']['overrides'])) {
            // Le personalizzazioni devono riferirsi ad alimenti della versione scelta.
            $allowed = MenuItem::where('menu_version_id', $data['next']['menu_version_id'] ?? 0)->pluck('id')->all();
            foreach ($data['next']['overrides'] as &$o) {
                abort_unless(in_array((int) $o['menu_item_id'], $allowed, true), 422, 'Personalizzazione non valida.');
                if (isset($o['quantity'])) {
                    $o['quantity'] = str_replace(',', '.', $o['quantity']);
                }
            }
            unset($o);
        }
        if ((float) $data['weight_kg'] <= 0) {
            return back()->withErrors(['weight_kg' => 'Il peso deve essere positivo.']);
        }

        $result = $register($patient, $request->user(), $data);

        return redirect()->route('patients.show', $patient)->with('success', 'Controllo registrato.')->with('result', $result);
    }

    /** Correzione retroattiva del peso: i delta sono ricalcolati, l'audit conserva valore precedente e motivo. */
    public function correct(Request $request, Visit $visit)
    {
        $patient = Patient::findOrFail($visit->patient_id);
        Gate::authorize('manage-patient', $patient);
        $data = $request->validate([
            'weight_kg' => ['required', 'regex:/^\d{2,3}([.,]\d{1,2})?$/'],
            'reason' => 'required|string|max:500',
        ]);
        $old = (string) $visit->weight_kg;
        $visit->update(['weight_kg' => str_replace(',', '.', $data['weight_kg'])]);
        Audit::log('visit.weight_corrected', $visit, ['old' => $old, 'new' => (string) $visit->weight_kg, 'reason' => $data['reason']]);

        return back()->with('success', 'Peso corretto; delta ricalcolati.');
    }

    public function storeEvent(Request $request, Period $period)
    {
        $this->authorizePeriod($period);
        $data = $request->validate([
            'kind' => 'required|in:pl,gita,altro',
            'starts_on' => 'required|date',
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
            'note' => 'nullable|string|max:1000',
        ]);
        $e = $period->events()->create($data + ['author_id' => $request->user()->id]);
        Audit::log('period_event.created', $e);

        return back()->with('success', 'Evento registrato.');
    }

    public function comparison(Request $request, Period $period)
    {
        $this->authorizePeriod($period);
        $data = $request->validate([
            'comparison_status' => 'required|in:pending,included,excluded',
            'comparison_reason' => 'nullable|required_if:comparison_status,excluded|string|max:1000',
        ]);
        $period->update($data + ['comparison_author_id' => $request->user()->id]);
        Audit::log('period.comparison', $period, ['status' => $data['comparison_status']]);

        return back()->with('success', 'Valutazione salvata.');
    }

    private function authorizePeriod(Period $period): void
    {
        Gate::authorize('manage-patient', Patient::findOrFail($period->pathway->patient_id));
    }
}
