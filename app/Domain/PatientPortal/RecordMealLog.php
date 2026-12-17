<?php

namespace App\Domain\PatientPortal;

use App\Domain\Audit\Audit;
use App\Models\MealLog;
use App\Models\PrescribedMeal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Registra/corregge/annulla la dichiarazione di un pasto. Aggiorna solo il diario,
 * mai la prescrizione. Concorrenza ottimistica tramite "version" (409 se obsoleta).
 */
class RecordMealLog
{
    public function record(PrescribedMeal $meal, User $actor, array $data): MealLog
    {
        if ($meal->cancelled_at) {
            throw ValidationException::withMessages(['meal' => 'Questo pasto non è più in programma.']);
        }
        if ($meal->local_date->toDateString() > now($meal->prescription->patient->timezone ?? 'Europe/Rome')->toDateString()) {
            throw ValidationException::withMessages(['meal' => 'Non è possibile registrare pasti dei giorni futuri.']);
        }
        if ($data['status'] === 'modified' && empty($data['deviations']) && blank($data['note'] ?? null)) {
            throw ValidationException::withMessages(['note' => 'Descrivi cosa hai mangiato diversamente.']);
        }
        $choices = $data['status'] === 'skipped' ? [] : $this->choices($meal, $data['choices'] ?? []);
        $allowances = $data['status'] === 'skipped' ? [] : $this->allowances($meal, $data['allowances'] ?? [], $data['quick'] ?? false);

        return DB::transaction(function () use ($meal, $actor, $data, $choices, $allowances) {
            $log = MealLog::where('prescribed_meal_id', $meal->id)->lockForUpdate()->first();
            $quick = $data['quick'] ?? false;

            if ($log && ! $log->voided_at) {
                if ($quick) {
                    return $log; // doppio tocco sulla spunta: nessuna seconda registrazione
                }
                if ((int) ($data['version'] ?? 0) !== $log->version) {
                    throw new ConflictHttpException('Il pasto è stato aggiornato altrove. Ricarica la pagina.');
                }
            }

            $attrs = [
                'status' => $data['status'],
                'choices' => $choices ?: null,
                'allowances' => $allowances ?: null,
                'note' => $data['note'] ?? null,
                'consumed_at' => $data['consumed_at'] ?? null,
                'recorded_at' => now(),
                'actor_id' => $actor->id,
                'voided_at' => null,
            ];
            if ($log) {
                $log->update($attrs + ['version' => $log->version + 1]);
                $log->deviations()->delete();
            } else {
                $log = MealLog::create($attrs + ['prescribed_meal_id' => $meal->id, 'version' => 1]);
            }
            foreach ($data['status'] === 'modified' ? ($data['deviations'] ?? []) : [] as $dv) {
                $log->deviations()->create(collect($dv)->only(['kind', 'item_ref', 'actual_food', 'quantity', 'unit', 'note'])->all());
            }
            $this->revision($log, $actor);
            Audit::log('meal_log.recorded', $log, ['status' => $log->status, 'version' => $log->version]);

            return $log;
        });
    }

    public function void(PrescribedMeal $meal, User $actor): void
    {
        DB::transaction(function () use ($meal, $actor) {
            $log = MealLog::where('prescribed_meal_id', $meal->id)->whereNull('voided_at')->lockForUpdate()->first();
            if (! $log) {
                return;
            }
            $log->update(['voided_at' => now(), 'version' => $log->version + 1]);
            $this->revision($log, $actor);
            Audit::log('meal_log.voided', $log);
        });
    }

    /**
     * Alternative autorizzate scelte dal paziente. Solo alternative presenti nella prescrizione:
     * una sostituzione non autorizzata resta una variazione ("Sostituito"). Scegliere l'alimento
     * principale equivale a non indicare nulla.
     *
     * @return array<int, array{ref:int, food:string}>
     */
    private function choices(PrescribedMeal $meal, array $choices): array
    {
        $items = collect($meal->snapshot)->keyBy(fn ($i) => (int) ($i['ref'] ?? 0));
        $out = [];
        foreach ($choices as $c) {
            $item = $items->get((int) $c['ref']);
            $alt = collect($item['alternatives'] ?? [])->first(fn ($a) => mb_strtolower($a['food']) === mb_strtolower(trim($c['food'])));
            if (! $item || (! $alt && mb_strtolower($item['food'] ?? '') !== mb_strtolower(trim($c['food'])))) {
                throw ValidationException::withMessages(['choices' => 'Alternativa non prevista per questo pasto.']);
            }
            if ($alt) {
                $out[(int) $c['ref']] = ['ref' => (int) $c['ref'], 'food' => $alt['food']];
            }
        }

        return array_values($out);
    }

    /**
     * Quanto il paziente ha usato delle quote giornaliere previste in questo pasto (es. cucchiaini
     * d'olio): obbligatorio per i pasti consumati, perché serve al conteggio della giornata.
     *
     * @return array<int, array{ref:string, amount:string}>
     */
    private function allowances(PrescribedMeal $meal, array $given, bool $quick): array
    {
        $expected = DailyPlan::allowancesFor($meal);
        if (! $expected) {
            return [];
        }
        $byRef = collect($given)->keyBy('ref');
        $out = [];
        foreach ($expected as $q) {
            $g = $byRef->get($q['ref']);
            if (! $g) {
                if ($quick && MealLog::where('prescribed_meal_id', $meal->id)->whereNull('voided_at')->exists()) {
                    continue; // doppio tocco su un pasto già registrato: gestito più avanti
                }
                throw ValidationException::withMessages(['allowances' => "Indica quanti {$q['measure']} di {$q['food']} hai usato."]);
            }
            $out[] = ['ref' => $q['ref'], 'amount' => rtrim(rtrim(number_format((float) str_replace(',', '.', $g['amount']), 2, '.', ''), '0'), '.')];
        }

        return $out;
    }

    private function revision(MealLog $log, User $actor): void
    {
        $log->revisions()->create([
            'version' => $log->version,
            'data' => $log->only(['status', 'choices', 'allowances', 'note', 'consumed_at', 'voided_at']) + ['deviations' => $log->deviations()->get(['kind', 'item_ref', 'actual_food', 'quantity', 'unit', 'note'])->toArray()],
            'actor_id' => $actor->id,
            'recorded_at' => now(),
        ]);
    }
}
