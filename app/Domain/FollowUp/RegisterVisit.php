<?php

namespace App\Domain\FollowUp;

use App\Domain\Audit\Audit;
use App\Domain\Nutrition\IssuePrescription;
use App\Models\MenuVersion;
use App\Models\Pathway;
use App\Models\Patient;
use App\Models\Period;
use App\Models\PrescribedMeal;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra un controllo Cn in un'unica transazione:
 *  - chiude il periodo aperto (il peso di Cn conclude il menu precedente) e vi registra gli eventi;
 *  - opzionalmente consegna un nuovo menu / apre un periodo fuori programma;
 *  - un controllo finale può non aprire alcun periodo.
 * Il menu consegnato a Cn NON è quello cui si attribuisce la variazione appena osservata.
 * I delta sono calcolati dal server, mai accettati dal client.
 */
class RegisterVisit
{
    public function __construct(private IssuePrescription $issue) {}

    /**
     * @param  array{visited_at:string, weight_kg:string, notes?:?string, waist_cm?:?string, hip_cm?:?string,
     *               events?:array, next?:?array, idempotency_key?:?string}  $data
     * @return array{visit_id:int, closed_period_id:?int, opened_period_id:?int, delta_kg:?string, delta_pct:?string, replayed:bool}
     */
    public function __invoke(Patient $patient, User $author, array $data): array
    {
        if (! empty($data['idempotency_key']) && $existing = Visit::where('idempotency_key', $data['idempotency_key'])->first()) {
            if ($existing->patient_id !== $patient->id) {
                throw ValidationException::withMessages(['idempotency_key' => 'Chiave non valida.']);
            }

            return $this->result($existing, true);
        }

        return DB::transaction(function () use ($patient, $author, $data) {
            // Lock transazionale del percorso: un solo periodo aperto per percorso.
            $pathway = Pathway::where('patient_id', $patient->id)->where('status', 'open')->lockForUpdate()->first();
            if (! $pathway) {
                $pathway = Pathway::create([
                    'patient_id' => $patient->id,
                    'started_on' => $data['visited_at'],
                    'phase' => 'initial',
                    'status' => 'open',
                ]);
            }

            $last = Visit::where('patient_id', $patient->id)->orderByDesc('visited_at')->first();
            if ($last && $last->visited_at->toDateString() >= $data['visited_at']) {
                throw ValidationException::withMessages(['visited_at' => 'La data deve essere successiva all\'ultimo controllo ('.$last->visited_at->format('d/m/Y').').']);
            }

            $visit = Visit::create([
                'patient_id' => $patient->id,
                'pathway_id' => $pathway->id,
                'visited_at' => $data['visited_at'],
                'weight_kg' => $data['weight_kg'],
                'waist_cm' => $data['waist_cm'] ?? null,
                'hip_cm' => $data['hip_cm'] ?? null,
                'notes' => $data['notes'] ?? null,
                'author_id' => $author->id,
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ]);

            $open = Period::where('pathway_id', $pathway->id)->where('status', 'open')->lockForUpdate()->first();
            if ($open) {
                $open->update(['end_visit_id' => $visit->id, 'status' => 'closed']);
                foreach ($data['events'] ?? [] as $e) {
                    $open->events()->create([
                        'kind' => $e['kind'],
                        'starts_on' => $e['starts_on'],
                        'ends_on' => $e['ends_on'] ?? null,
                        'note' => $e['note'] ?? null,
                        'author_id' => $author->id,
                    ]);
                }
                Audit::log('period.closed', $open);
            } elseif (! empty($data['events'])) {
                throw ValidationException::withMessages(['events' => 'Nessun periodo aperto a cui associare gli eventi.']);
            }

            $next = $data['next'] ?? null;
            $newStart = $data['visited_at'];
            if ($next) {
                $newStart = $next['starts_on'] ?? $data['visited_at'];
            }
            // Le occorrenze future non registrate del menu precedente non sono più valide.
            PrescribedMeal::where('patient_id', $patient->id)
                ->whereNull('cancelled_at')
                ->whereDate('local_date', '>=', $newStart)
                ->whereDoesntHave('log')
                ->update(['cancelled_at' => now()]);

            $opened = null;
            if ($next) {
                $prescription = null;
                if (! empty($next['menu_version_id'])) {
                    $version = MenuVersion::findOrFail($next['menu_version_id']);
                    $prescription = ($this->issue)(
                        $patient, $version, $author, $newStart,
                        (int) ($next['planned_days'] ?? 7),
                        $next['overrides'] ?? [],
                        $next['instructions'] ?? null,
                        $next['allowances'] ?? [],
                    );
                } elseif (($next['kind'] ?? null) !== 'off_program') {
                    throw ValidationException::withMessages(['next.menu_version_id' => 'Selezionare il menu da consegnare oppure un periodo fuori programma.']);
                }

                $opened = Period::create([
                    'pathway_id' => $pathway->id,
                    'start_visit_id' => $visit->id,
                    'prescription_id' => $prescription?->id,
                    'kind' => $next['kind'],
                    'module_number' => $next['module_number'] ?? null,
                    'status' => 'open',
                ]);
                Audit::log('period.opened', $opened);
            }

            Audit::log('visit.created', $visit);

            return $this->result($visit, false, $open?->id, $opened?->id);
        });
    }

    private function result(Visit $visit, bool $replayed, ?int $closedId = null, ?int $openedId = null): array
    {
        $closed = $closedId ? Period::find($closedId) : Period::where('end_visit_id', $visit->id)->first();
        $opened = $openedId ? Period::find($openedId) : Period::where('start_visit_id', $visit->id)->first();
        $trend = $closed ? WeightTrend::between((string) $closed->startVisit->weight_kg, (string) $visit->weight_kg) : null;

        return [
            'visit_id' => $visit->id,
            'closed_period_id' => $closed?->id,
            'opened_period_id' => $opened?->id,
            'delta_kg' => $trend['delta_kg'] ?? null,
            'delta_pct' => $trend['delta_pct'] ?? null,
            'replayed' => $replayed,
        ];
    }
}
