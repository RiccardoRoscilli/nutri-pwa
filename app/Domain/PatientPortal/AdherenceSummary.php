<?php

namespace App\Domain\PatientPortal;

use App\Models\Period;
use App\Models\PrescribedMeal;
use App\Models\Prescription;

/**
 * Riepilogo professionale per periodo (§12.1). Non confonde assenza di dati e mancata aderenza:
 * copertura diario = dichiarati/previsti; aderenza dichiarata = rispettati/dichiarati (N/D se 0).
 * La valutabilità clinica resta manuale.
 */
class AdherenceSummary
{
    public function forPeriod(Period $period): array
    {
        $today = now('Europe/Rome')->toDateString();
        $end = $period->endVisit?->visited_at->toDateString();

        $meals = PrescribedMeal::where('prescription_id', $period->prescription_id)
            ->with('log')
            ->when($end, fn ($q) => $q->whereDate('local_date', '<', $end), fn ($q) => $q->whereDate('local_date', '<=', $today))
            ->get()
            ->filter(fn ($m) => $m->cancelled_at === null || $m->log !== null);

        $expected = $meals->count();
        $c = ['followed' => 0, 'modified' => 0, 'skipped' => 0];
        $alternatives = [];
        foreach ($meals as $m) {
            if (! $m->log) {
                continue;
            }
            $c[$m->log->status]++;
            if ($m->log->status !== 'skipped') {
                $this->tallyChoices($alternatives, $m);
            }
        }
        $declared = array_sum($c);

        return [
            'expected' => $expected,
            'followed' => $c['followed'],
            'modified' => $c['modified'],
            'skipped' => $c['skipped'],
            'not_recorded' => $expected - $declared,
            'coverage' => self::ratio($declared, $expected),
            'declared_adherence' => self::ratio($c['followed'], $declared),
            'followed_over_expected' => self::ratio($c['followed'], $expected),
            'alternatives' => array_values($alternatives),
            'allowances' => $this->allowances($period, $meals),
        ];
    }

    /**
     * Quote giornaliere (limite massimo, es. olio): per ogni giorno con tutti i pasti previsti
     * dichiarati, se il totale è entro il limite. I giorni incompleti sono contati a parte.
     */
    private function allowances(Period $period, $meals): array
    {
        $snap = Prescription::find($period->prescription_id)?->snapshot_json['allowances'] ?? [];
        $out = [];
        foreach ($snap as $q) {
            $max = (float) ($q['portion_label'] ? $q['portions'] : $q['quantity']);
            $days = ['complete' => 0, 'within' => 0, 'over' => 0, 'incomplete' => 0];
            $total = 0.0;
            foreach ($meals->groupBy(fn ($m) => $m->local_date->toDateString()) as $dayMeals) {
                $expected = $dayMeals->filter(fn ($m) => in_array($m->meal_key, $q['meal_keys'] ?? [], true) && $m->log?->status !== 'skipped');
                if ($expected->isEmpty()) {
                    continue;
                }
                $declared = $expected->map(fn ($m) => collect($m->log?->allowances ?? [])->firstWhere('ref', $q['ref']))->filter();
                if ($declared->count() < $expected->count()) {
                    $days['incomplete']++;

                    continue;
                }
                $used = $declared->sum(fn ($d) => (float) $d['amount']);
                $total += $used;
                $days['complete']++;
                $days[$used > $max + 1e-9 ? 'over' : 'within']++;
            }
            $avg = $days['complete'] ? $total / $days['complete'] : null;
            $out[] = [
                'food' => $q['food'], 'measure' => $q['portion_label'] ?: $q['unit'], 'max' => $max, 'unit' => $q['unit'],
                'days' => $days,
                'average' => $avg !== null ? round($avg, 2) : null,
                'average_unit' => $avg !== null && $q['portion_label'] && $max > 0 ? round($avg * (float) $q['quantity'] / $max, 1) : null,
            ];
        }

        return $out;
    }

    /**
     * Scelte tra alimento principale e alternative autorizzate, per alimento e pasto
     * (es. Cena · Pesce: Pesce 3, Pollo 9 su 12 pasti dichiarati).
     */
    private function tallyChoices(array &$out, PrescribedMeal $m): void
    {
        $chosen = collect($m->log->choices ?? [])->pluck('food', 'ref');
        foreach ($m->snapshot as $item) {
            if (empty($item['alternatives'])) {
                continue;
            }
            $key = $m->meal_key.'|'.$item['food'];
            $out[$key] ??= ['meal_key' => $m->meal_key, 'food' => $item['food'], 'total' => 0, 'choices' => [$item['food'] => 0]];
            $food = $chosen->get($item['ref'] ?? null) ?? $item['food'];
            $out[$key]['total']++;
            $out[$key]['choices'][$food] = ($out[$key]['choices'][$food] ?? 0) + 1;
        }
    }

    /** @return array{num:int, den:int, pct:?int} pct null = N/D */
    public static function ratio(int $num, int $den): array
    {
        return ['num' => $num, 'den' => $den, 'pct' => $den > 0 ? (int) round($num * 100 / $den) : null];
    }
}
