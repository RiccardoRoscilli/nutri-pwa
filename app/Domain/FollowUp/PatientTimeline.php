<?php

namespace App\Domain\FollowUp;

use App\Domain\PatientPortal\AdherenceSummary;
use App\Models\Patient;
use App\Models\Period;
use App\Models\Visit;

/**
 * Cronologia dei controlli con delta per periodo (attribuito al periodo concluso)
 * e delta complessivo, sempre ricalcolati dai pesi registrati.
 */
class PatientTimeline
{
    public function __construct(private AdherenceSummary $adherence) {}

    public function forPatient(Patient $patient): array
    {
        $visits = Visit::where('patient_id', $patient->id)->orderBy('visited_at')->get();
        $periods = Period::whereIn('pathway_id', $patient->pathways()->pluck('id'))
            ->with(['events', 'prescription', 'startVisit', 'endVisit'])
            ->orderBy('id')->get();

        $first = $visits->first();
        $prev = null;
        $rows = [];
        foreach ($visits as $v) {
            $closed = $periods->firstWhere('end_visit_id', $v->id);
            $opened = $periods->firstWhere('start_visit_id', $v->id);
            $rows[] = [
                'id' => $v->id,
                'visited_at' => $v->visited_at->toDateString(),
                'weight_kg' => (string) $v->weight_kg,
                'waist_cm' => $v->waist_cm !== null ? (string) $v->waist_cm : null,
                'notes' => $v->notes,
                'delta_from_previous' => $prev ? WeightTrend::between((string) $prev->weight_kg, (string) $v->weight_kg) : null,
                'delta_from_start' => $first && $first->id !== $v->id ? WeightTrend::between((string) $first->weight_kg, (string) $v->weight_kg) : null,
                'closed_period' => $closed ? $this->period($closed) : null,
                'opened_period' => $opened ? $this->period($opened) : null,
            ];
            $prev = $v;
        }

        $current = $periods->firstWhere('status', 'open');

        return [
            'visits' => array_reverse($rows),
            'current_period' => $current ? $this->period($current) : null,
            'overall' => $first && $prev && $first->id !== $prev->id ? WeightTrend::between((string) $first->weight_kg, (string) $prev->weight_kg) : null,
            'chart' => $visits->map(fn ($v) => ['date' => $v->visited_at->toDateString(), 'weight' => (float) $v->weight_kg])->values(),
        ];
    }

    public function period(Period $p): array
    {
        $snap = $p->prescription?->snapshot_json;

        return [
            'id' => $p->id,
            'kind' => $p->kind,
            'module_number' => $p->module_number,
            'status' => $p->status,
            'menu_code' => $snap['menu']['code'] ?? null,
            'menu_version' => $snap['version'] ?? null,
            'prescription_id' => $p->prescription?->public_id,
            'starts_on' => $p->startVisit->visited_at->toDateString(),
            'ends_on' => $p->endVisit?->visited_at->toDateString(),
            'delta' => $p->endVisit ? WeightTrend::between((string) $p->startVisit->weight_kg, (string) $p->endVisit->weight_kg) : null,
            'comparison_status' => $p->comparison_status,
            'comparison_reason' => $p->comparison_reason,
            'events' => $p->events->map(fn ($e) => [
                'id' => $e->id, 'kind' => $e->kind, 'starts_on' => $e->starts_on->toDateString(),
                'ends_on' => $e->ends_on?->toDateString(), 'note' => $e->note,
            ])->values(),
            'adherence' => $p->prescription_id ? $this->adherence->forPeriod($p) : null,
        ];
    }
}
