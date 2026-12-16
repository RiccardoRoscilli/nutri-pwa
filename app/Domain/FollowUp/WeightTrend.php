<?php

namespace App\Domain\FollowUp;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Δ kg = peso finale − peso iniziale; Δ % = Δ kg / peso iniziale × 100.
 * Aritmetica decimale (mai float) sui pesi. Valori negativi = calo.
 */
class WeightTrend
{
    /** @return array{delta_kg: string, delta_pct: string}|null */
    public static function between(?string $initial, ?string $final): ?array
    {
        if ($initial === null || $final === null) {
            return null;
        }

        $i = BigDecimal::of($initial);
        $f = BigDecimal::of($final);
        if ($i->isZero()) {
            return null;
        }
        $delta = $f->minus($i);

        return [
            'delta_kg' => (string) $delta->toScale(2, RoundingMode::HalfUp),
            'delta_pct' => (string) $delta->multipliedBy(100)->dividedBy($i, 2, RoundingMode::HalfUp),
        ];
    }
}
