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
 * Prescrizione = copia immutabile della versione di menu + grammature personalizzate.
 * Una successiva modifica del catalogo non altera quanto già consegnato.
 * Nessuna sostituzione automatica: solo modifiche manuali di quantità/nota per alimento.
 */
class IssuePrescription
{
    /**
     * @param  array<int, array{menu_item_id:int, quantity?:string|null, note?:string|null}>  $overrides
     */
    public function __invoke(Patient $patient, MenuVersion $version, User $author, string $startsOn, int $plannedDays, array $overrides = [], ?string $instructions = null): Prescription
    {
        if ($version->status !== 'published') {
            throw ValidationException::withMessages(['next.menu_version_id' => 'Si può consegnare solo una versione pubblicata.']);
        }

        $version->loadMissing('items.food', 'menu');
        $byId = collect($overrides)->keyBy('menu_item_id');

        $meals = [];
        foreach ($version->items as $item) {
            $o = $byId->get($item->id);
            $quantity = $o && array_key_exists('quantity', $o) && $o['quantity'] !== null && $o['quantity'] !== ''
                ? (string) $o['quantity'] : ($item->quantity !== null ? (string) $item->quantity : null);
            $meals[$item->day][$item->meal_key][] = [
                'ref' => $item->id,
                'food' => $item->food?->name,
                'quantity' => $quantity,
                'standard_quantity' => $item->quantity !== null ? (string) $item->quantity : null,
                'personalized' => $quantity !== ($item->quantity !== null ? (string) $item->quantity : null),
                'unit' => $item->unit,
                'mode' => $item->quantity_mode,
                'note' => ($o['note'] ?? null) ?: $item->note,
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
