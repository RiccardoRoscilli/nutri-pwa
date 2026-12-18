<?php

namespace App\Http\Controllers\Pro;

use App\Domain\Audit\Audit;
use App\Domain\FollowUp\PatientTimeline;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DocumentVersion;
use App\Models\Food;
use App\Models\LabTest;
use App\Models\MenuVersion;
use App\Models\Patient;
use App\Models\PatientEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;

class PatientController extends Controller
{
    public function home(Request $request)
    {
        $uid = $request->user()->id;
        $recentIds = AuditLog::where('actor_id', $uid)->where('action', 'patient.viewed')
            ->orderByDesc('occurred_at')->limit(50)->pluck('entity_id')->unique()->take(6)->values();
        $recent = Patient::whereIn('id', $recentIds)->where('owner_id', $uid)->get()
            ->sortBy(fn ($p) => $recentIds->search($p->id))->values();

        $pendingEvents = PatientEvent::whereIn('patient_id', Patient::where('owner_id', $uid)->select('id'))
            ->where('review_status', 'pending')->orderByDesc('created_at')->limit(10)->get();
        $patients = Patient::whereIn('id', $pendingEvents->pluck('patient_id'))->get()->keyBy('id');

        return Inertia::render('Pro/Home', [
            'recent' => $recent->map(fn ($p) => $this->card($p)),
            'pendingEvents' => $pendingEvents->map(fn ($e) => [
                'id' => $e->id, 'kind' => $e->kind, 'starts_on' => $e->starts_on->toDateString(),
                'ends_on' => $e->ends_on?->toDateString(), 'note' => $e->note,
                'patient' => $this->card($patients[$e->patient_id]),
            ]),
        ]);
    }

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $patients = Patient::where('owner_id', $request->user()->id)
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                    ->orWhere('tax_code', 'like', $like)->orWhere('public_id', 'like', $like));
            })
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(20)->withQueryString()
            ->through(fn ($p) => $this->card($p));

        return Inertia::render('Pro/Patients/Index', ['patients' => $patients, 'q' => $q]);
    }

    public function create()
    {
        return Inertia::render('Pro/Patients/Create');
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $patient = Patient::create(collect($data)->except(['height_cm', 'activity_level', 'anamnesis', 'weight_history', 'notes'])->all() + ['owner_id' => $request->user()->id]);
        $patient->profile()->create(collect($data)->only(['height_cm', 'activity_level', 'anamnesis', 'weight_history', 'notes'])->all());
        Audit::log('patient.created', $patient);

        return redirect()->route('patients.show', $patient)->with('success', 'Paziente creato.');
    }

    public function show(Request $request, Patient $patient, PatientTimeline $timeline)
    {
        Gate::authorize('manage-patient', $patient);
        Audit::log('patient.viewed', $patient);
        $patient->load(['profile', 'therapies', 'labReports.results.test', 'account.user']);
        $acks = \App\Models\DocumentAcknowledgement::where('patient_id', $patient->id)->with(['documentVersion', 'attachment'])
            ->orderByDesc('explained_at')->orderByDesc('id')->get();

        return Inertia::render('Pro/Patients/Show', [
            'tab' => $request->query('tab', 'controlli'),
            'patient' => $this->card($patient) + [
                'birth_date' => $patient->birth_date?->toDateString(), 'birth_place' => $patient->birth_place,
                'guardians' => $patient->guardians ?? [],
                'tax_code' => $patient->tax_code, 'email' => $patient->email, 'phone' => $patient->phone,
                'address' => $patient->address, 'status' => $patient->status,
                'profile' => $patient->profile?->only(['height_cm', 'activity_level', 'anamnesis', 'weight_history', 'notes', 'version']),
            ],
            'therapies' => $patient->therapies->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'dose' => $t->dose, 'frequency' => $t->frequency,
                'starts_on' => $t->starts_on?->toDateString(), 'ends_on' => $t->ends_on?->toDateString(), 'notes' => $t->notes,
            ]),
            'timeline' => $timeline->forPatient($patient),
            'labReports' => $patient->labReports->sortByDesc('collected_on')->values()->map(fn ($r) => [
                'id' => $r->id, 'collected_on' => $r->collected_on->toDateString(), 'laboratory' => $r->laboratory, 'notes' => $r->notes,
                'results' => $r->results->map(fn ($x) => [
                    'test_code' => $x->test->code, 'test' => $x->test->name,
                    'value' => $x->value_numeric !== null ? rtrim(rtrim((string) $x->value_numeric, '0'), '.') : $x->value_text,
                    'unit' => $x->unit, 'reference_range' => $x->reference_range,
                ]),
            ]),
            'labImport' => \App\Support\Gemini\GeminiClient::enabled(),
            'labTests' => LabTest::where('active', true)->orderBy('category')->orderBy('name')->get(['id', 'code', 'name', 'default_unit', 'category']),
            'documents' => [
                'versions' => DocumentVersion::orderBy('kind')->orderByDesc('version')->get(['id', 'kind', 'version', 'title']),
                'acknowledgements' => $acks->map(fn ($a) => [
                    'id' => $a->id, 'kind' => $a->documentVersion->kind, 'title' => $a->documentVersion->title, 'version' => $a->documentVersion->version,
                    'explained_at' => $a->explained_at->toDateString(), 'mode' => $a->mode,
                    'attachment' => $a->attachment ? ['url' => route('attachments.show', $a->attachment), 'name' => $a->attachment->original_name, 'mime' => $a->attachment->mime] : null,
                ]),
                'consents' => $this->consents($acks),
                'forms' => [
                    'privacy' => ['url' => route('patients.privacy-form', $patient), 'missing' => \App\Domain\Documents\PrivacyForm::missing($patient), 'draft' => false],
                    'consenso' => ['url' => route('patients.consent-form', $patient), 'missing' => \App\Domain\Documents\ConsentForm::missing($patient),
                        'draft' => ! \App\Domain\Documents\ConsentForm::data($patient)['approved']],
                ],
                'prescriptions' => $patient->prescriptions()->orderByDesc('issued_at')->get()->map(fn ($p) => [
                    'id' => $p->public_id, 'code' => $p->snapshot_json['menu']['code'] ?? '', 'version' => $p->snapshot_json['version'] ?? null,
                    'issued_at' => $p->issued_at->toIso8601String(), 'starts_on' => $p->starts_on->toDateString(), 'planned_days' => $p->planned_days,
                ]),
            ],
            'portal' => app(PortalAdminController::class)->summary($patient),
        ]);
    }

    public function update(Request $request, Patient $patient)
    {
        Gate::authorize('manage-patient', $patient);
        $data = $this->validated($request);
        $patient->update(collect($data)->except(['height_cm', 'activity_level', 'anamnesis', 'weight_history', 'notes'])->all());
        $profile = $patient->profile()->firstOrCreate([]);
        $profile->fill(collect($data)->only(['height_cm', 'activity_level', 'anamnesis', 'weight_history', 'notes'])->all());
        if ($profile->isDirty()) {
            $profile->version++;
            $profile->save();
        }
        Audit::log('patient.updated', $patient, ['fields' => array_keys($patient->getChanges())]);

        return back()->with('success', 'Profilo aggiornato.');
    }

    public function storeTherapy(Request $request, Patient $patient)
    {
        Gate::authorize('manage-patient', $patient);
        $data = $request->validate([
            'name' => 'required|string|max:255', 'dose' => 'nullable|string|max:255', 'frequency' => 'nullable|string|max:255',
            'starts_on' => 'nullable|date', 'ends_on' => 'nullable|date|after_or_equal:starts_on', 'notes' => 'nullable|string|max:2000',
        ]);
        $t = $patient->therapies()->create($data);
        Audit::log('therapy.created', $t);

        return back()->with('success', 'Terapia aggiunta.');
    }

    public function newVisit(Patient $patient, PatientTimeline $timeline)
    {
        Gate::authorize('manage-patient', $patient);
        $uid = request()->user()->id;
        $versions = MenuVersion::with('menu')->where('status', 'published')
            ->whereHas('menu', fn ($m) => $m->where('owner_id', $uid))->get()
            ->sortBy(fn ($v) => [! $v->menu->is_initial, $v->menu->code])->values();

        return Inertia::render('Pro/Visits/Create', [
            'patient' => $this->card($patient),
            'timeline' => $timeline->forPatient($patient),
            'menuVersions' => $versions->map(fn ($v) => [
                'id' => $v->id, 'code' => $v->menu->code, 'name' => $v->menu->name, 'kind' => $v->menu->kind,
                'is_initial' => $v->menu->is_initial, 'version' => $v->version, 'days' => $v->days,
                'items' => $v->items()->with('food', 'alternatives.food')->get()->map(fn ($i) => [
                    'id' => $i->id, 'day' => $i->day, 'meal_key' => $i->meal_key, 'food' => $i->food?->name,
                    'quantity' => $i->quantity !== null ? (string) $i->quantity : null, 'unit' => $i->unit, 'mode' => $i->quantity_mode, 'note' => $i->note,
                    'alternatives' => $i->alternatives->map(fn ($a) => [
                        'food' => $a->food->name, 'quantity' => $a->quantity !== null ? (string) $a->quantity : null, 'unit' => $a->unit, 'mode' => $a->quantity_mode,
                    ])->values(),
                ]),
                'allowances' => $v->allowances()->with('food')->get()->map(fn ($q) => [
                    'id' => $q->id, 'food' => $q->food->name, 'quantity' => (string) $q->quantity, 'unit' => $q->unit,
                    'portions' => $q->portions !== null ? (string) $q->portions : null, 'portion_label' => $q->portion_label, 'meal_keys' => $q->meal_keys,
                ]),
            ]),
            'foods' => Food::where('owner_id', $uid)->orderBy('name')->pluck('name'),
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function card(Patient $p): array
    {
        return [
            'id' => $p->public_id,
            'first_name' => $p->first_name,
            'last_name' => $p->last_name,
            'sex' => $p->sex,
            'age' => $p->birth_date?->age,
            'last_visit' => ($v = $p->visits()->latest('visited_at')->first()) ? ['visited_at' => $v->visited_at->toDateString(), 'weight_kg' => (string) $v->weight_kg] : null,
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'birth_date' => 'nullable|date|before:today',
            'birth_place' => 'nullable|string|max:100',
            'sex' => 'nullable|in:F,M,X',
            'tax_code' => ['nullable', 'string', 'size:16', 'regex:/^[A-Za-z0-9]+$/'],
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'guardians' => 'nullable|array|max:2',
            'guardians.*.name' => 'nullable|string|max:150',
            'guardians.*.birth_place' => 'nullable|string|max:100',
            'guardians.*.birth_date' => 'nullable|date|before:today',
            'height_cm' => 'nullable|numeric|between:50,250',
            'activity_level' => 'nullable|string|max:40',
            'anamnesis' => 'nullable|string|max:10000',
            'weight_history' => 'nullable|string|max:5000',
            'notes' => 'nullable|string|max:10000',
        ], ['guardians.*.birth_date.before' => 'La data di nascita del genitore deve essere passata.']);

        // Genitori o tutori: solo per i minorenni, righe vuote scartate.
        $minor = ! empty($data['birth_date']) && \Illuminate\Support\Carbon::parse($data['birth_date'])->age < 18;
        $guardians = collect($data['guardians'] ?? [])
            ->map(fn ($g) => array_map(fn ($v) => is_string($v) ? trim($v) : $v, array_intersect_key((array) $g, array_flip(['name', 'birth_place', 'birth_date']))))
            ->filter(fn ($g) => filled($g['name'] ?? null))->values()->all();
        $data['guardians'] = $minor && $guardians ? $guardians : null;

        return $data;
    }

    /**
     * Stato di informativa privacy e consenso informato: firmato (con o senza copia caricata) o mancante.
     * Conta l'ultima registrazione con modalità "firma"; le semplici consegne non valgono come firma.
     */
    private function consents($acks): array
    {
        return collect(['privacy' => 'Informativa privacy', 'consenso' => 'Consenso informato'])->map(function ($label, $kind) use ($acks) {
            $signed = $acks->first(fn ($a) => $a->documentVersion->kind === $kind && $a->mode === 'firma');

            return ['kind' => $kind, 'label' => $label, 'signed_on' => $signed?->explained_at->toDateString(), 'has_copy' => (bool) $signed?->attachment_id,
                'url' => $signed?->attachment ? route('attachments.show', $signed->attachment) : null];
        })->values()->all();
    }
}
