<?php

namespace App\Domain\Nutrition;

/**
 * Pasti previsti dalla struttura dei menu. Etichette e orari predefiniti sono proposte
 * configurabili (orari personalizzabili per paziente in meal_schedules).
 */
class MealKeys
{
    public const ALL = [
        'colazione' => ['label' => 'Colazione', 'time' => '07:30'],
        'spuntino' => ['label' => 'Spuntino', 'time' => '10:30'],
        'pranzo' => ['label' => 'Pranzo', 'time' => '13:00'],
        'merenda' => ['label' => 'Merenda', 'time' => '16:30'],
        'cena' => ['label' => 'Cena', 'time' => '20:00'],
    ];

    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    public static function label(string $key): string
    {
        return self::ALL[$key]['label'] ?? ucfirst($key);
    }

    public static function order(string $key): int
    {
        $i = array_search($key, self::keys(), true);

        return $i === false ? 99 : $i;
    }
}
