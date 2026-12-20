<?php

namespace Tests\Feature;

use App\Domain\Nutrition\PublishMenuVersion;
use App\Models\AuditLog;
use App\Models\Food;
use App\Models\Menu;
use App\Models\MenuVersion;
use App\Models\Patient;
use App\Models\Period;
use App\Models\PrescribedMeal;
use App\Models\Prescription;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClinicalFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $pro;

    private Patient $patient;

    private MenuVersion $m1;

    private MenuVersion $m2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pro = User::factory()->create(['role' => 'professional']);
        $this->patient = Patient::create(['first_name' => 'Test', 'last_name' => 'Paziente', 'owner_id' => $this->pro->id]);
        $this->m1 = $this->menu('T-M1', true);
        $this->m2 = $this->menu('T-M2', false);
    }

    private function menu(string $code, bool $initial): MenuVersion
    {
        $menu = Menu::create(['owner_id' => $this->pro->id, 'code' => $code, 'name' => $code, 'kind' => 'module', 'is_initial' => $initial]);
        $v = MenuVersion::create(['menu_id' => $menu->id, 'version' => 1, 'days' => 2, 'author_id' => $this->pro->id]);
        $food = Food::firstOrCreate(['owner_id' => $this->pro->id, 'name' => 'Yogurt']);
        foreach ([1, 2] as $day) {
            $v->items()->create(['day' => $day, 'meal_key' => 'merenda', 'food_id' => $food->id, 'quantity' => 125, 'unit' => 'g', 'quantity_mode' => 'fixed']);
            $v->items()->create(['day' => $day, 'meal_key' => 'pranzo', 'food_id' => $food->id, 'quantity' => 100, 'unit' => 'g', 'quantity_mode' => 'fixed']);
        }

        return (new PublishMenuVersion)($v->fresh());
    }

    private function visit(string $date, string $weight, ?array $next, array $extra = [])
    {
        return $this->actingAs($this->pro)->post("/patients/{$this->patient->public_id}/visits", [
            'visited_at' => $date, 'weight_kg' => $weight, 'next' => $next, 'idempotency_key' => (string) Str::uuid(),
        ] + $extra);
    }

    public function test_first_visit_opens_common_menu_with_personalized_quantity(): void
    {
        $item = $this->m1->items()->where('meal_key', 'merenda')->first();
        $this->visit(now()->subDays(7)->toDateString(), '80,0', [
            'kind' => 'module', 'module_number' => 1, 'menu_version_id' => $this->m1->id, 'planned_days' => 7,
            'overrides' => [['menu_item_id' => $item->id, 'quantity' => '150']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $period = Period::sole();
        $this->assertSame('open', $period->status);
        $this->assertSame(1, $period->module_number);
        $snap = $period->prescription->snapshot_json;
        $this->assertSame('T-M1', $snap['menu']['code']);
        $merenda = collect($snap['meals'][1]['merenda'])->firstWhere('ref', $item->id);
        $this->assertSame('150', $merenda['quantity']);
        $this->assertTrue($merenda['personalized']);
        $this->assertSame(14, PrescribedMeal::count()); // 7 giorni × 2 pasti
    }

    public function test_second_visit_attributes_delta_to_previous_period_and_records_events(): void
    {
        $this->visit(now()->subDays(14)->toDateString(), '80.00', ['kind' => 'module', 'module_number' => 1, 'menu_version_id' => $this->m1->id, 'planned_days' => 7]);
        $this->visit(now()->subDays(7)->toDateString(), '79.20', ['kind' => 'module', 'module_number' => 2, 'menu_version_id' => $this->m2->id, 'planned_days' => 7], [
            'events' => [['kind' => 'pl', 'starts_on' => now()->subDays(10)->toDateString(), 'note' => 'cena'], ['kind' => 'gita', 'starts_on' => now()->subDays(12)->toDateString(), 'ends_on' => now()->subDays(10)->toDateString()]],
        ])->assertSessionHas('result', fn ($r) => $r['delta_kg'] === '-0.80' && $r['delta_pct'] === '-1.00');

        $closed = Period::where('status', 'closed')->sole();
        $this->assertSame('T-M1', $closed->prescription->snapshot_json['menu']['code']); // il delta va al menu concluso
        $this->assertCount(2, $closed->events);
        $open = Period::where('status', 'open')->sole();
        $this->assertSame(2, $open->module_number); // impostato dalla professionista, nessuna progressione automatica
    }

    public function test_final_visit_without_new_menu_and_off_program(): void
    {
        $this->visit(now()->subDays(14)->toDateString(), '80', ['kind' => 'module', 'module_number' => 1, 'menu_version_id' => $this->m1->id]);
        $this->visit(now()->subDays(7)->toDateString(), '79', ['kind' => 'off_program']);
        $this->assertSame('off_program', Period::where('status', 'open')->sole()->kind);
        $this->assertNull(Period::where('status', 'open')->sole()->prescription_id);

        $this->visit(now()->toDateString(), '78.9', null)->assertSessionHasNoErrors();
        $this->assertSame(0, Period::where('status', 'open')->count());
        $this->assertSame(3, Visit::count());
    }

    public function test_visit_date_must_be_chronological_and_double_submit_is_idempotent(): void
    {
        $key = (string) Str::uuid();
        $payload = ['visited_at' => now()->subDay()->toDateString(), 'weight_kg' => '80', 'next' => ['kind' => 'module', 'menu_version_id' => $this->m1->id], 'idempotency_key' => $key];
        $this->actingAs($this->pro)->post("/patients/{$this->patient->public_id}/visits", $payload);
        $this->actingAs($this->pro)->post("/patients/{$this->patient->public_id}/visits", $payload);
        $this->assertSame(1, Visit::count());

        $this->visit(now()->subDays(3)->toDateString(), '79', null)->assertSessionHasErrors('visited_at');
    }

    public function test_weight_correction_recalculates_delta_and_is_audited(): void
    {
        $this->visit(now()->subDays(14)->toDateString(), '80', ['kind' => 'module', 'menu_version_id' => $this->m1->id]);
        $this->visit(now()->subDays(7)->toDateString(), '79.2', ['kind' => 'module', 'menu_version_id' => $this->m2->id]);
        $first = Visit::orderBy('visited_at')->first();
        $this->actingAs($this->pro)->patch("/visits/{$first->id}/weight", ['weight_kg' => '81,0', 'reason' => 'errore di trascrizione'])->assertSessionHasNoErrors();

        $timeline = app(\App\Domain\FollowUp\PatientTimeline::class)->forPatient($this->patient);
        $this->assertSame('-1.80', $timeline['visits'][0]['closed_period']['delta']['delta_kg']);
        $log = AuditLog::where('action', 'visit.weight_corrected')->sole();
        $this->assertSame('80.00', $log->metadata['old']);
    }

    public function test_new_menu_version_does_not_alter_issued_prescriptions(): void
    {
        $this->visit(now()->subDays(2)->toDateString(), '80', ['kind' => 'module', 'menu_version_id' => $this->m1->id]);
        $before = Prescription::sole()->snapshot_json;

        $this->actingAs($this->pro)->post("/menus/{$this->m1->menu_id}/versions")->assertRedirect();
        $draft = MenuVersion::where('menu_id', $this->m1->menu_id)->where('status', 'draft')->sole();
        $this->actingAs($this->pro)->put("/menu-versions/{$draft->id}", ['days' => 1, 'items' => [['day' => 1, 'meal_key' => 'cena', 'food' => 'Pesce', 'quantity' => '200', 'unit' => 'g', 'mode' => 'fixed']]])->assertSessionHasNoErrors();
        $this->actingAs($this->pro)->post("/menu-versions/{$draft->id}/publish")->assertSessionHasNoErrors();

        $this->assertSame('archived', $this->m1->fresh()->status);
        $this->assertEquals($before, Prescription::sole()->snapshot_json);
        $this->actingAs($this->pro)->put("/menu-versions/{$draft->id}", ['days' => 1, 'items' => []])->assertStatus(409);
    }

    public function test_professional_cannot_access_other_professionals_patients(): void
    {
        $other = User::factory()->create(['role' => 'professional']);
        $this->actingAs($other)->get("/patients/{$this->patient->public_id}")->assertForbidden();
        $this->actingAs($other)->post("/patients/{$this->patient->public_id}/visits", ['visited_at' => now()->toDateString(), 'weight_kg' => '80', 'idempotency_key' => 'x'])->assertForbidden();
        $this->actingAs($other)->get('/patients')->assertOk()->assertInertia(fn ($p) => $p->where('patients.total', 0));
    }

    public function test_lab_results_keep_missing_values_null(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $glu = \App\Models\LabTest::where('code', 'GLU')->first();
        $ins = \App\Models\LabTest::where('code', 'INS')->first();
        $this->actingAs($this->pro)->post("/patients/{$this->patient->public_id}/lab-reports", [
            'collected_on' => now()->toDateString(),
            'results' => [['lab_test_id' => $glu->id, 'value' => '92', 'unit' => 'mg/dL'], ['lab_test_id' => $ins->id, 'value' => '', 'unit' => 'µU/mL']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\LabResult::count());
    }

    public function test_pages_render(): void
    {
        $this->visit(now()->subDays(2)->toDateString(), '80', ['kind' => 'module', 'menu_version_id' => $this->m1->id]);
        $id = $this->patient->public_id;
        foreach (['/home', '/patients', '/patients/create', "/patients/$id", "/patients/$id/visits/create", '/menus', "/menu-versions/{$this->m1->id}", '/mfa/setup'] as $url) {
            $this->actingAs($this->pro)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        }
        $p = Prescription::sole();
        $res = $this->actingAs($this->pro)->get("/prescrizioni/{$p->public_id}/stampa")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertStringContainsString('attachment; filename="Menu T-M1', $res->headers->get('Content-Disposition'));
        $this->assertStringContainsString('T-M1', view('print.prescription', \App\Http\Controllers\Pro\PrescriptionController::data($p))->render());
    }
}
