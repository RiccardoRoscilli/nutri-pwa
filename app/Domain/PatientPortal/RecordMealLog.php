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

        return DB::transaction(function () use ($meal, $actor, $data) {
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

    private function revision(MealLog $log, User $actor): void
    {
        $log->revisions()->create([
            'version' => $log->version,
            'data' => $log->only(['status', 'note', 'consumed_at', 'voided_at']) + ['deviations' => $log->deviations()->get(['kind', 'item_ref', 'actual_food', 'quantity', 'unit', 'note'])->toArray()],
            'actor_id' => $actor->id,
            'recorded_at' => now(),
        ]);
    }
}
