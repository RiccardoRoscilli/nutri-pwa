<?php

namespace App\Domain\PatientPortal;

use App\Models\PrescribedMeal;
use App\Models\Period;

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
        foreach ($meals as $m) {
            if ($m->log) {
                $c[$m->log->status]++;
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
        ];
    }

    /** @return array{num:int, den:int, pct:?int} pct null = N/D */
    public static function ratio(int $num, int $den): array
    {
        return ['num' => $num, 'den' => $den, 'pct' => $den > 0 ? (int) round($num * 100 / $den) : null];
    }
}
