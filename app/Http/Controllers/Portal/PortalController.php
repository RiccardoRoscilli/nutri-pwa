<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Audit\Audit;
use App\Domain\Devices\ScaleProviderInterface;
use App\Domain\Nutrition\MealKeys;
use App\Domain\PatientPortal\DailyPlan;
use App\Domain\PatientPortal\RecordMealLog;
use App\Http\Controllers\Controller;
use App\Models\BodyMeasurement;
use App\Models\DeviceConnection;
use App\Models\HydrationLog;
use App\Models\InAppNotification;
use App\Models\MealSchedule;
use App\Models\NotificationPreference;
use App\Models\Patient;
use App\Models\PatientEvent;
use App\Models\Period;
use App\Models\PrescribedMeal;
use App\Models\Prescription;
use App\Models\PushSubscription;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Throwable;

/**
 * Portale paziente. Il paziente è SEMPRE ricavato dall'identità autenticata, mai dal payload.
 * Nessun salvataggio offline: in assenza di rete l'interfaccia blocca le azioni.
 */
class PortalController extends Controller
{
    public const NOTIFICATION_CATEGORIES = ['meals', 'water', 'weigh', 'menu', 'summary'];

    private function patient(Request $request): Patient
    {
        return $request->user()->linkedPatient() ?? abort(403);
    }

    private function localToday(Patient $p): string
    {
        return now($p->timezone)->toDateString();
    }

    public function today(Request $request, DailyPlan $plan)
    {
        $p = $this->patient($request);
        $date = $this->date($request, $p);

        return Inertia::render('Portal/Today', [
            'firstName' => $p->first_name,
            'plan' => $plan->for($p, $date),
            'isToday' => $date === $this->localToday($p),
            'today' => $this->localToday($p),
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function diet(Request $request, DailyPlan $plan)
    {
        $p = $this->patient($request);
        $date = $this->date($request, $p);
        $meals = $plan->meals($p, $date);
        $prescriptionId = $meals ? PrescribedMeal::find($meals[0]['id'])->prescription->public_id : null;
        $range = PrescribedMeal::where('patient_id', $p->id)->whereNull('cancelled_at')
            ->selectRaw('min(local_date) as min_d, max(local_date) as max_d')->first();

        return Inertia::render('Portal/Diet', [
            'date' => $date,
            'today' => $this->localToday($p),
            'meals' => $meals,
            'prescriptionId' => $prescriptionId,
            'range' => ['min' => $range?->min_d ? substr($range->min_d, 0, 10) : null, 'max' => $range?->max_d ? substr($range->max_d, 0, 10) : null],
        ]);
    }

    public function progress(Request $request, DailyPlan $plan)
    {
        $p = $this->patient($request);
        $studio = Visit::where('patient_id', $p->id)->orderBy('visited_at')->get()
            ->map(fn ($v) => ['date' => $v->visited_at->toDateString(), 'weight' => (string) $v->weight_kg, 'source' => 'studio']);
        $home = BodyMeasurement::where('patient_id', $p->id)->where('status', 'valid')->orderBy('measured_at')->get()
            ->map(fn ($m) => ['date' => $m->local_date->toDateString(), 'weight' => (string) $m->weight_kg, 'source' => $m->source, 'measured_at' => $m->measured_at->toIso8601String()]);

        // Riepilogo ultimi 7 giorni: i giorni senza dati restano distinti da zero.
        $week = [];
        $t = CarbonImmutable::parse($this->localToday($p));
        for ($i = 6; $i >= 0; $i--) {
            $d = $t->subDays($i)->toDateString();
            $day = $plan->for($p, $d);
            $week[] = [
                'date' => $d,
                'goals_done' => $day['goals']['done'],
                'goals_total' => $day['goals']['total'],
                'water_ml' => $day['hydration']['total_ml'],
                'water_target' => $day['hydration']['target_ml'],
                'meals_declared' => count(array_filter($day['meals'], fn ($m) => $m['status'] !== 'pending')),
                'meals_expected' => count($day['meals']),
            ];
        }

        return Inertia::render('Portal/Progress', ['studio' => $studio, 'home' => $home, 'week' => $week]);
    }

    public function profile(Request $request)
    {
        $p = $this->patient($request);
        $prefs = NotificationPreference::where('patient_id', $p->id)->get()->keyBy('category');
        $schedules = MealSchedule::where('patient_id', $p->id)->get()->keyBy('meal_key');
        $conn = DeviceConnection::where('patient_id', $p->id)->where('status', '!=', 'disconnected')->latest()->first();

        return Inertia::render('Portal/Profile', [
            'patient' => ['first_name' => $p->first_name, 'last_name' => $p->last_name, 'email' => $request->user()->email, 'timezone' => $p->timezone],
            'preferences' => collect(self::NOTIFICATION_CATEGORIES)->map(fn ($c) => [
                'category' => $c,
                'enabled' => (bool) ($prefs[$c]->enabled ?? false),
                'quiet_start' => $prefs[$c]->quiet_start ?? '22:00',
                'quiet_end' => $prefs[$c]->quiet_end ?? '07:00',
                'interval_min' => $prefs[$c]->interval_min ?? ($c === 'water' ? 120 : null),
            ]),
            'mealTimes' => collect(MealKeys::ALL)->map(fn ($v, $k) => ['meal_key' => $k, 'label' => $v['label'], 'time' => $schedules[$k]->local_time ?? $v['time']])->values(),
            'device' => $conn ? ['id' => $conn->id, 'provider' => $conn->provider, 'status' => $conn->status, 'last_success_at' => $conn->last_success_at?->toIso8601String(), 'last_error' => $conn->last_error] : null,
            'withingsConfigured' => app(ScaleProviderInterface::class)->isConfigured(),
            'vapidPublicKey' => config('services.webpush.public_key'),
            'notifications' => InAppNotification::where('user_id', $request->user()->id)->latest()->limit(20)->get(['id', 'title', 'link', 'read_at', 'created_at']),
            'prescriptions' => Prescription::where('patient_id', $p->id)->orderByDesc('issued_at')->get()
                ->map(fn ($x) => ['id' => $x->public_id, 'code' => $x->snapshot_json['menu']['code'] ?? '', 'starts_on' => $x->starts_on->toDateString(), 'planned_days' => $x->planned_days]),
        ]);
    }

    // --- Pasti ------------------------------------------------------------------

    public function logMeal(Request $request, PrescribedMeal $meal, RecordMealLog $recorder)
    {
        $p = $this->patient($request);
        abort_unless($meal->patient_id === $p->id, 404);
        $data = $request->validate([
            'status' => 'required|in:followed,modified,skipped',
            'quick' => 'boolean',
            'note' => 'nullable|string|max:1000',
            'consumed_at' => 'nullable|date',
            'version' => 'nullable|integer',
            'allowances' => 'array|max:10',
            'allowances.*.ref' => 'required|string|max:40',
            'allowances.*.amount' => ['required', 'regex:/^\d{1,4}([.,]\d{1,2})?$/'],
            'choices' => 'array|max:30',
            'choices.*.ref' => 'required|integer',
            'choices.*.food' => 'required|string|max:120',
            'deviations' => 'array|max:20',
            'deviations.*.kind' => 'required|in:added,omitted,substituted,quantity,pl,other',
            'deviations.*.item_ref' => 'nullable|string|max:120',
            'deviations.*.actual_food' => 'nullable|string|max:120',
            'deviations.*.quantity' => ['nullable', 'regex:/^\d{1,5}([.,]\d{1,2})?$/'],
            'deviations.*.unit' => 'nullable|string|max:20',
            'deviations.*.note' => 'nullable|string|max:500',
        ]);
        foreach ($data['deviations'] ?? [] as $i => $d) {
            if (isset($d['quantity'])) {
                $data['deviations'][$i]['quantity'] = str_replace(',', '.', $d['quantity']);
            }
        }
        $recorder->record($meal, $request->user(), $data);

        return back();
    }

    public function voidMeal(Request $request, PrescribedMeal $meal, RecordMealLog $recorder)
    {
        $p = $this->patient($request);
        abort_unless($meal->patient_id === $p->id, 404);
        $recorder->void($meal, $request->user());

        return back();
    }

    // --- Idratazione --------------------------------------------------------------

    public function addWater(Request $request)
    {
        $p = $this->patient($request);
        $data = $request->validate([
            'amount_ml' => 'required|integer|between:10,3000',
            'date' => 'nullable|date|before_or_equal:today',
            'idempotency_key' => 'required|string|max:64',
        ]);
        if (HydrationLog::where('idempotency_key', $data['idempotency_key'])->exists()) {
            return back(); // doppio invio
        }
        $now = now();
        $localDate = $data['date'] ?? $now->copy()->setTimezone($p->timezone)->toDateString();
        $log = HydrationLog::create([
            'patient_id' => $p->id, 'amount_ml' => $data['amount_ml'],
            'consumed_at' => $localDate === $this->localToday($p) ? $now : CarbonImmutable::parse($localDate.' 12:00', $p->timezone)->utc(),
            'local_date' => $localDate, 'recorded_at' => $now, 'source' => 'manual',
            'idempotency_key' => $data['idempotency_key'],
        ]);
        Audit::log('hydration.added', $log);

        return back();
    }

    public function voidWater(Request $request, HydrationLog $log)
    {
        $p = $this->patient($request);
        abort_unless($log->patient_id === $p->id, 404);
        $log->update(['voided_at' => now()]);
        Audit::log('hydration.voided', $log);

        return back();
    }

    // --- Eventi e pesate ------------------------------------------------------------

    public function addEvent(Request $request)
    {
        $p = $this->patient($request);
        $data = $request->validate([
            'kind' => 'required|in:pl,gita,ricorrenza,altro',
            'starts_on' => 'required|date',
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
            'note' => 'nullable|string|max:1000',
        ]);
        $period = Period::whereIn('pathway_id', $p->pathways()->select('id'))->where('status', 'open')->first();
        $e = PatientEvent::create($data + ['patient_id' => $p->id, 'period_id' => $period?->id, 'review_status' => 'pending']);
        Audit::log('patient_event.reported', $e);

        return back()->with('success', 'Segnalazione inviata alla professionista.');
    }

    public function addWeight(Request $request)
    {
        $p = $this->patient($request);
        $data = $request->validate(['weight_kg' => ['required', 'regex:/^\d{2,3}([.,]\d{1,2})?$/']]);
        $now = now();
        $m = BodyMeasurement::create([
            'patient_id' => $p->id, 'measured_at' => $now, 'local_date' => $now->copy()->setTimezone($p->timezone)->toDateString(),
            'weight_kg' => str_replace(',', '.', $data['weight_kg']), 'source' => 'home_manual', 'status' => 'valid',
        ]);
        Audit::log('body_measurement.manual', $m);

        return back()->with('success', 'Peso registrato.');
    }

    // --- Preferenze e notifiche -------------------------------------------------------

    public function savePreferences(Request $request)
    {
        $p = $this->patient($request);
        $data = $request->validate([
            'timezone' => 'required|timezone:all',
            'preferences' => 'required|array',
            'preferences.*.category' => 'required|in:'.implode(',', self::NOTIFICATION_CATEGORIES),
            'preferences.*.enabled' => 'boolean',
            'preferences.*.quiet_start' => 'nullable|date_format:H:i',
            'preferences.*.quiet_end' => 'nullable|date_format:H:i',
            'preferences.*.interval_min' => 'nullable|integer|between:30,600',
            'meal_times' => 'array',
            'meal_times.*.meal_key' => 'required|in:'.implode(',', MealKeys::keys()),
            'meal_times.*.time' => 'required|date_format:H:i',
        ]);
        DB::transaction(function () use ($p, $data) {
            $p->update(['timezone' => $data['timezone']]);
            foreach ($data['preferences'] as $pref) {
                NotificationPreference::updateOrCreate(
                    ['patient_id' => $p->id, 'category' => $pref['category']],
                    collect($pref)->only(['enabled', 'quiet_start', 'quiet_end', 'interval_min'])->all() + ['timezone' => $data['timezone']]
                );
            }
            foreach ($data['meal_times'] ?? [] as $mt) {
                MealSchedule::updateOrCreate(
                    ['patient_id' => $p->id, 'meal_key' => $mt['meal_key']],
                    ['local_time' => $mt['time'], 'timezone' => $data['timezone'], 'effective_from' => $this->localToday($p)]
                );
            }
        });

        return back()->with('success', 'Preferenze salvate.');
    }

    public function storePushSubscription(Request $request)
    {
        $data = $request->validate(['endpoint' => 'required|url|max:2000', 'keys' => 'required|array', 'keys.p256dh' => 'required|string', 'keys.auth' => 'required|string']);
        PushSubscription::updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            ['user_id' => $request->user()->id, 'endpoint' => $data['endpoint'], 'keys' => json_encode($data['keys']), 'revoked_at' => null]
        );

        return response()->noContent();
    }

    public function destroyPushSubscription(Request $request)
    {
        $data = $request->validate(['endpoint' => 'required|string']);
        PushSubscription::where('endpoint_hash', hash('sha256', $data['endpoint']))->where('user_id', $request->user()->id)->update(['revoked_at' => now()]);

        return response()->noContent();
    }

    public function readNotifications(Request $request)
    {
        InAppNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    // --- Bilancia ---------------------------------------------------------------------

    public function connectWithings(Request $request, ScaleProviderInterface $provider)
    {
        $p = $this->patient($request);
        if (! $provider->isConfigured()) {
            return back()->with('error', 'Il collegamento della bilancia non è ancora disponibile.');
        }
        $state = Str::random(40);
        $request->session()->put('withings_state', ['state' => $state, 'patient_id' => $p->id]);

        return Inertia::location($provider->authorize($state));
    }

    public function withingsCallback(Request $request, ScaleProviderInterface $provider)
    {
        $p = $this->patient($request);
        $expected = $request->session()->pull('withings_state'); // state monouso
        abort_unless($expected && hash_equals($expected['state'], (string) $request->query('state')) && $expected['patient_id'] === $p->id, 403);
        try {
            $res = $provider->exchangeCode((string) $request->query('code'));
            $conn = DeviceConnection::create([
                'patient_id' => $p->id, 'provider' => 'withings', 'external_user_id' => $res['external_user_id'],
                'encrypted_tokens' => $res['tokens'], 'token_expires_at' => $res['expires_at'], 'status' => 'active',
            ]);
            Audit::log('device.connected', $conn);
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('me.profile')->with('error', 'Collegamento non riuscito. Riprova più tardi.');
        }

        return redirect()->route('me.profile')->with('success', 'Bilancia collegata.');
    }

    public function disconnectDevice(Request $request, DeviceConnection $connection, ScaleProviderInterface $provider)
    {
        $p = $this->patient($request);
        abort_unless($connection->patient_id === $p->id, 404);
        $provider->disconnect($connection);
        Audit::log('device.disconnected', $connection);

        return back()->with('success', 'Bilancia scollegata.');
    }

    private function date(Request $request, Patient $p): string
    {
        $d = $request->query('date');

        return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : $this->localToday($p);
    }
}
