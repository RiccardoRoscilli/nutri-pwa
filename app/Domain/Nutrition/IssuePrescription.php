<?php

namespace App\Domain\Nutrition;

use App\Domain\Audit\Audit;
use App\Models\MealSchedule;
use App\Models\MenuVersion;
use App\Models\Patient;
use App\Models\PrescribedMeal;
use App\Models\Prescription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Prescrizione = copia immutabile della versione di menu + personalizzazioni per il paziente.
 * Una successiva modifica del catalogo non altera quanto già consegnato.
 * Nessuna sostituzione automatica: la professionista può, per alimento, cambiare quantità,
 * sostituire l'alimento principale e decidere le alternative autorizzate (togliere quelle
 * del catalogo, es. per allergie, o aggiungerne).
 */
class IssuePrescription
{
    /**
     * @param  array<int, array{menu_item_id:int, quantity?:string|null, note?:string|null, food?:string|null, alternatives?:array<int, array{food:string, quantity?:string|null, unit?:string|null, mode?:string|null}>}>  $overrides
     */
    /**
     * @param  array<int, array{allowance_id:int, quantity?:string|null, portions?:string|null}>  $allowanceOverrides
     */
    public function __invoke(Patient $patient, MenuVersion $version, User $author, string $startsOn, int $plannedDays, array $overrides = [], ?string $instructions = null, array $allowanceOverrides = []): Prescription
    {
        if ($version->status !== 'published') {
            throw ValidationException::withMessages(['next.menu_version_id' => 'Si può consegnare solo una versione pubblicata.']);
        }

        $version->loadMissing('items.food', 'items.alternatives.food', 'allowances.food', 'menu');
        $byId = collect($overrides)->keyBy('menu_item_id');

        $meals = [];
        foreach ($version->items as $item) {
            $o = $byId->get($item->id);
            $standard = self::qty($item->quantity);
            $quantity = $o && filled($o['quantity'] ?? null) ? self::qty($o['quantity']) : $standard;
            $food = $o && filled($o['food'] ?? null) ? trim($o['food']) : $item->food?->name;
            $alternatives = $this->alternatives($item, $o);
            $meals[$item->day][$item->meal_key][] = [
                'ref' => $item->id,
                'food' => $food,
                'standard_food' => $food !== $item->food?->name ? $item->food?->name : null,
                'quantity' => $quantity,
                'standard_quantity' => $standard,
                'personalized' => $quantity !== $standard || $food !== $item->food?->name || $alternatives['changed'],
                'unit' => $item->unit,
                'mode' => $item->quantity_mode,
                'note' => ($o['note'] ?? null) ?: $item->note,
                'alternatives' => $alternatives['list'],
            ];
        }

        $prescription = Prescription::create([
            'patient_id' => $patient->id,
            'menu_version_id' => $version->id,
            'snapshot_json' => [
                'menu' => ['code' => $version->menu->code, 'name' => $version->menu->name, 'kind' => $version->menu->kind],
                'version' => $version->version,
                'days' => $version->days,
                'meals' => $meals,
                'allowances' => $this->allowances($version, $allowanceOverrides),
            ],
            'instructions' => $instructions,
            'starts_on' => $startsOn,
            'planned_days' => $plannedDays,
            'issued_at' => now(),
            'author_id' => $author->id,
            'supersedes_id' => $patient->prescriptions()->latest('id')->value('id'),
        ]);

        $this->generateMeals($patient, $prescription);
        Audit::log('prescription.issued', $prescription, ['menu_version_id' => $version->id]);

        return $prescription;
    }

    /**
     * Alternative autorizzate per il paziente. Senza personalizzazione valgono quelle del catalogo;
     * con "alternatives" nella personalizzazione la lista indicata le sostituisce tutte.
     *
     * @return array{list: array<int, array<string, mixed>>, changed: bool}
     */
    private function alternatives($item, ?array $o): array
    {
        $catalog = $item->alternatives->mapWithKeys(fn ($a) => [mb_strtolower($a->food->name) => $a]);
        $fromCatalog = $item->alternatives->map(fn ($a) => [
            'food' => $a->food->name,
            'quantity' => self::qty($a->quantity),
            'standard_quantity' => self::qty($a->quantity),
            'unit' => $a->unit,
            'mode' => $a->quantity_mode,
            'note' => $a->note,
            'added' => false,
        ])->values()->all();

        if (! $o || ! array_key_exists('alternatives', $o) || $o['alternatives'] === null) {
            return ['list' => $fromCatalog, 'changed' => false];
        }

        $list = [];
        foreach ($o['alternatives'] as $a) {
            $name = trim($a['food'] ?? '');
            if ($name === '') {
                continue;
            }
            $base = $catalog->get(mb_strtolower($name));
            $mode = $a['mode'] ?? $base?->quantity_mode ?? 'fixed';
            $list[] = [
                'food' => $base?->food->name ?? $name,
                'quantity' => $mode === 'fixed' ? (filled($a['quantity'] ?? null) ? self::qty($a['quantity']) : self::qty($base?->quantity)) : null,
                'standard_quantity' => self::qty($base?->quantity),
                'unit' => $mode === 'fixed' ? (($a['unit'] ?? null) ?: $base?->unit ?? 'g') : null,
                'mode' => $mode,
                'note' => $base?->note,
                'added' => $base === null,
            ];
        }
        $strip = fn ($l) => array_map(fn ($x) => [$x['food'], $x['quantity'], $x['unit'], $x['mode']], $l);

        return ['list' => $list, 'changed' => $strip($list) !== $strip($fromCatalog)];
    }

    /**
     * Quote giornaliere (limite massimo da distribuire nella giornata), con eventuale
     * personalizzazione di quantità e misure pratiche per il paziente.
     *
     * @return array<int, array<string, mixed>>
     */
    private function allowances(MenuVersion $version, array $overrides): array
    {
        $byId = collect($overrides)->keyBy('allowance_id');

        return $version->allowances->map(function ($q) use ($byId) {
            $o = $byId->get($q->id);
            $quantity = $o && filled($o['quantity'] ?? null) ? self::qty($o['quantity']) : self::qty($q->quantity);
            $portions = $q->portion_label && $o && filled($o['portions'] ?? null) ? self::qty($o['portions']) : self::qty($q->portions);

            return [
                'ref' => 'q'.$q->id,
                'food' => $q->food->name,
                'quantity' => $quantity,
                'standard_quantity' => self::qty($q->quantity),
                'unit' => $q->unit,
                'portions' => $q->portion_label ? $portions : null,
                'standard_portions' => self::qty($q->portions),
                'portion_label' => $q->portion_label,
                'meal_keys' => $q->meal_keys,
                'note' => $q->note,
                'personalized' => $quantity !== self::qty($q->quantity) || ($q->portion_label && $portions !== self::qty($q->portions)),
            ];
        })->values()->all();
    }

    /** Quantità normalizzata come stringa decimale senza zeri finali ("150.00" → "150"). */
    private static function qty(mixed $q): ?string
    {
        if ($q === null || $q === '') {
            return null;
        }
        $s = str_replace(',', '.', (string) $q);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    /** Genera le occorrenze giornaliere dei pasti prescritti. */
    public function generateMeals(Patient $patient, Prescription $prescription): void
    {
        $schedule = MealSchedule::where('patient_id', $patient->id)
            ->orderBy('effective_from')->get()->keyBy('meal_key');
        $snap = $prescription->snapshot_json;
        $days = max(1, (int) $snap['days']);
        $start = CarbonImmutable::parse($prescription->starts_on);

        for ($i = 0; $i < $prescription->planned_days; $i++) {
            $programDay = ($i % $days) + 1;
            foreach ($snap['meals'][$programDay] ?? [] as $mealKey => $items) {
                PrescribedMeal::create([
                    'prescription_id' => $prescription->id,
                    'patient_id' => $patient->id,
                    'local_date' => $start->addDays($i)->toDateString(),
                    'program_day' => $programDay,
                    'meal_key' => $mealKey,
                    'scheduled_time' => $schedule->get($mealKey)?->local_time ?? MealKeys::ALL[$mealKey]['time'] ?? null,
                    'snapshot' => $items,
                ]);
            }
        }
    }
}
