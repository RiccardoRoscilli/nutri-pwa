<?php

namespace App\Http\Controllers\Pro;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\DocumentAcknowledgement;
use App\Models\DocumentVersion;
use App\Models\GoalAssignment;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\PatientEvent;
use App\Models\PatientInvitation;
use App\Models\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** Gestione, lato professionista, di accesso al portale, obiettivi e segnalazioni del paziente. */
class PortalAdminController extends Controller
{
    public function summary(Patient $patient): array
    {
        $today = now($patient->timezone)->toDateString();
        $goal = fn ($type) => GoalAssignment::where('patient_id', $patient->id)->where('type', $type)
            ->whereDate('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today))
            ->latest('effective_from')->first();
        $account = PatientAccount::where('patient_id', $patient->id)->with('user')->first();
        $inv = PatientInvitation::where('patient_id', $patient->id)->whereNull('used_at')->whereNull('revoked_at')
            ->where('expires_at', '>', now())->latest()->first();

        return [
            'account' => $account ? ['status' => $account->status, 'email' => $account->user->email] : null,
            'pending_invitation' => $inv ? ['expires_at' => $inv->expires_at->toIso8601String()] : null,
            'hydration_target' => $goal('hydration')?->target,
            'weigh_days' => $goal('weigh_days')?->options ?? [],
            'events' => PatientEvent::where('patient_id', $patient->id)->orderByDesc('starts_on')->limit(20)->get()
                ->map(fn ($e) => ['id' => $e->id, 'kind' => $e->kind, 'starts_on' => $e->starts_on->toDateString(), 'ends_on' => $e->ends_on?->toDateString(), 'note' => $e->note, 'review_status' => $e->review_status]),
        ];
    }

    public function invite(Request $request, Patient $patient)
    {
        Gate::authorize('manage-patient', $patient);
        $token = Str::random(48);
        DB::transaction(function () use ($patient, $request, $token) {
            PatientInvitation::where('patient_id', $patient->id)->whereNull('used_at')->update(['revoked_at' => now()]);
            $inv = PatientInvitation::create([
                'patient_id' => $patient->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
                'author_id' => $request->user()->id,
            ]);
            Audit::log('portal.invitation_created', $inv);
        });

        // Il link è mostrato una sola volta: va consegnato al paziente (in futuro via email).
        return back()->with('success', 'Invito creato, valido 7 giorni.')->with('result', ['invite_url' => route('invitation.show', $token)]);
    }

    public function revoke(Patient $patient)
    {
        Gate::authorize('manage-patient', $patient);
        $account = PatientAccount::where('patient_id', $patient->id)->firstOrFail();
        $account->update(['status' => 'revoked']);
        DB::table('sessions')->where('user_id', $account->user_id)->delete(); // revoca sessioni
        Audit::log('portal.access_revoked', $account);

        return back()->with('success', 'Accesso al portale revocato.');
    }

    public function goals(Request $request, Patient $patient)
    {
        Gate::authorize('manage-patient', $patient);
        $data = $request->validate([
            'hydration_target' => 'nullable|integer|between:500,6000',
            'weigh_days' => 'array',
            'weigh_days.*' => 'integer|between:1,7',
            'effective_from' => 'required|date',
        ]);
        DB::transaction(function () use ($data, $patient, $request) {
            foreach (['hydration' => $data['hydration_target'] ?? null, 'weigh_days' => $data['weigh_days'] ?? []] as $type => $value) {
                // Modifica con decorrenza: chiude l'assegnazione precedente senza cancellarla.
                GoalAssignment::where('patient_id', $patient->id)->where('type', $type)->whereNull('effective_to')
                    ->update(['effective_to' => \Carbon\Carbon::parse($data['effective_from'])->subDay()->toDateString()]);
                if ($value === null || $value === []) {
                    continue;
                }
                $g = GoalAssignment::create([
                    'patient_id' => $patient->id, 'type' => $type,
                    'target' => $type === 'hydration' ? $value : null,
                    'unit' => $type === 'hydration' ? 'ml' : null,
                    'options' => $type === 'weigh_days' ? array_values(array_map('intval', $value)) : null,
                    'effective_from' => $data['effective_from'], 'author_id' => $request->user()->id,
                ]);
                Audit::log('goal.assigned', $g);
            }
        });

        return back()->with('success', 'Obiettivi aggiornati.');
    }

    public function reviewEvent(Request $request, PatientEvent $event)
    {
        Gate::authorize('manage-patient', Patient::findOrFail($event->patient_id));
        $event->update(['review_status' => 'reviewed']);
        Audit::log('patient_event.reviewed', $event);

        return back()->with('success', 'Segnalazione presa in carico.');
    }

    public function acknowledge(Request $request, Patient $patient)
    {
        Gate::authorize('manage-patient', $patient);
        $data = $request->validate([
            'document_version_id' => 'required|exists:document_versions,id',
            'explained_at' => 'required|date|before_or_equal:today',
            'mode' => 'required|in:consegna_spiegazione,consegna,firma',
            // Copia firmata (PDF o foto): tipo verificato sul contenuto, non sull'estensione.
            'file' => 'nullable|file|max:15360|mimetypes:application/pdf,image/jpeg,image/png,image/webp,image/heic,image/heif',
        ], [
            'file.mimetypes' => 'Carica un PDF o una foto (JPG, PNG, HEIC).',
            'file.max' => 'Il file supera i 15 MB.',
        ]);
        $file = $request->file('file');
        unset($data['file']);

        $a = DB::transaction(function () use ($data, $file, $patient, $request) {
            if ($file) {
                // Nome casuale nello storage privato: il nome originale resta solo nel database.
                $path = $file->storeAs("patients/{$patient->public_id}/documenti", Str::uuid().'.'.($file->guessExtension() ?: 'bin'), 'local');
                $att = Attachment::create([
                    'patient_id' => $patient->id, 'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
                    'private_path' => $path, 'mime' => $file->getMimeType(), 'size' => $file->getSize(),
                    'hash' => hash_file('sha256', $file->getRealPath()), 'author_id' => $request->user()->id,
                ]);
                Audit::log('attachment.uploaded', $att);
                $data['attachment_id'] = $att->id;
            }
            $a = DocumentAcknowledgement::create($data + ['patient_id' => $patient->id, 'author_id' => $request->user()->id]);
            Audit::log('document.acknowledged', $a);

            return $a;
        });

        return back()->with('success', $a->attachment_id ? 'Consegna registrata con la copia firmata.' : 'Consegna registrata.');
    }
}
