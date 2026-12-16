<?php

namespace App\Domain\PatientPortal;

use App\Domain\Nutrition\MealKeys;
use App\Models\BodyMeasurement;
use App\Models\DeviceConnection;
use App\Models\GoalAssignment;
use App\Models\HydrationLog;
use App\Models\Patient;
use App\Models\Period;
use App\Models\PrescribedMeal;
use App\Models\Visit;
use Carbon\CarbonImmutable;

/**
 * Costruisce la vista "Oggi" (e il calendario Dieta) per il paziente.
 * Mostra SOLO contenuti di prescrizioni consegnate: nessun menu inventato, nessuna nota interna.
 */
class DailyPlan
{
    public function for(Patient $patient, string $date): array
    {
        $d = CarbonImmutable::parse($date, $patient->timezone);
        $meals = $this->meals($patient, $date);

        $hydration = $this->hydration($patient, $date);
        $weigh = $this->weigh($patient, $d);

        $goals = [];
        foreach ($meals as $m) {
            $goals[] = ['key' => 'meal:'.$m['id'], 'label' => 'Registra '.mb_strtolower($m['label']), 'done' => $m['status'] !== 'pending'];
        }
        if ($hydration['target_ml']) {
            $goals[] = ['key' => 'water', 'label' => 'Obiettivo idrico', 'done' => $hydration['total_ml'] >= $hydration['target_ml']];
        }
        if ($weigh['scheduled']) {
            $goals[] = ['key' => 'weigh', 'label' => 'Pesata programmata', 'done' => $weigh['done']];
        }

        $program = null;
        if ($meals) {
            $first = PrescribedMeal::with('prescription')->find($meals[0]['id']);
            $period = Period::where('prescription_id', $first->prescription_id)->first();
            $program = [
                'menu_code' => $first->prescription->snapshot_json['menu']['code'] ?? null,
                'module_number' => $period?->module_number,
                'kind' => $period?->kind,
                'day' => $first->program_day,
            ];
        }

        return [
            'date' => $date,
            'program' => $program,
            'meals' => $meals,
            'hydration' => $hydration,
            'weigh' => $weigh,
            'goals' => [
                'items' => $goals,
                'done' => count(array_filter($goals, fn ($g) => $g['done'])),
                'total' => count($goals),
            ],
        ];
    }

    public function meals(Patient $patient, string $date): array
    {
        return PrescribedMeal::where('patient_id', $patient->id)
            ->whereDate('local_date', $date)
            ->whereNull('cancelled_at')
            ->with('log.deviations')
            ->get()
            ->sortBy(fn ($m) => MealKeys::order($m->meal_key))
            ->map(fn ($m) => [
                'id' => $m->id,
                'meal_key' => $m->meal_key,
                'label' => MealKeys::label($m->meal_key),
                'time' => $m->scheduled_time,
                'items' => collect($m->snapshot)->map(fn ($i) => [
                    'food' => $i['food'], 'quantity' => $i['quantity'], 'unit' => $i['unit'],
                    'mode' => $i['mode'], 'note' => $i['note'],
                ])->values(),
                'status' => $m->log?->status ?? 'pending',
                'log' => $m->log ? [
                    'version' => $m->log->version,
                    'note' => $m->log->note,
                    'deviations' => $m->log->deviations->map->only(['kind', 'item_ref', 'actual_food', 'quantity', 'unit', 'note'])->values(),
                ] : null,
            ])->values()->all();
    }

    public function hydration(Patient $patient, string $date): array
    {
        $logs = HydrationLog::where('patient_id', $patient->id)->whereDate('local_date', $date)
            ->whereNull('voided_at')->orderByDesc('consumed_at')->get();
        $goal = GoalAssignment::where('patient_id', $patient->id)->where('type', 'hydration')
            ->whereDate('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->latest('effective_from')->first();

        return [
            'total_ml' => (int) $logs->sum('amount_ml'),
            'target_ml' => $goal?->target,
            'logs' => $logs->map(fn ($l) => ['id' => $l->id, 'amount_ml' => $l->amount_ml, 'consumed_at' => $l->consumed_at->toIso8601String()])->values(),
        ];
    }

    public function weigh(Patient $patient, CarbonImmutable $d): array
    {
        $goal = GoalAssignment::where('patient_id', $patient->id)->where('type', 'weigh_days')
            ->whereDate('effective_from', '<=', $d->toDateString())
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $d->toDateString()))
            ->latest('effective_from')->first();
        $scheduled = $goal && in_array($d->isoWeekday(), $goal->options ?? [], true);

        $last = BodyMeasurement::where('patient_id', $patient->id)->where('status', 'valid')->latest('measured_at')->first();
        $studio = Visit::where('patient_id', $patient->id)->latest('visited_at')->first();
        $conn = DeviceConnection::where('patient_id', $patient->id)->where('status', '!=', 'disconnected')->latest()->first();

        return [
            'scheduled' => $scheduled,
            'done' => BodyMeasurement::where('patient_id', $patient->id)->where('status', 'valid')->whereDate('local_date', $d->toDateString())->exists(),
            'last' => $last ? ['weight_kg' => (string) $last->weight_kg, 'source' => $last->source, 'measured_at' => $last->measured_at->toIso8601String()] : null,
            'studio' => $studio ? ['weight_kg' => (string) $studio->weight_kg, 'date' => $studio->visited_at->toDateString()] : null,
            'device' => $conn ? ['provider' => $conn->provider, 'status' => $conn->status, 'last_success_at' => $conn->last_success_at?->toIso8601String(), 'last_error' => $conn->last_error] : null,
        ];
    }
}
