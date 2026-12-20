<?php

namespace Tests\Feature;

use App\Domain\Nutrition\PublishMenuVersion;
use App\Domain\PatientPortal\AdherenceSummary;
use App\Models\Menu;
use App\Models\MenuVersion;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\Period;
use App\Models\PrescribedMeal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Quota giornaliera (es. olio 10 g = 3 cucchiaini): limite massimo dichiarato a pranzo e cena. */
class DailyAllowanceTest extends TestCase
{
    use RefreshDatabase;

    private User $pro;

    private Patient $patient;

    private User $patientUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pro = User::factory()->create(['role' => 'professional']);
        $this->patient = Patient::create(['first_name' => 'Anna', 'last_name' => 'Prova', 'owner_id' => $this->pro->id]);
        $this->patientUser = User::factory()->create(['role' => 'patient']);
        PatientAccount::create(['patient_id' => $this->patient->id, 'user_id' => $this->patientUser->id, 'status' => 'active']);
    }

    private function menu(): MenuVersion
    {
        $menu = Menu::create(['owner_id' => $this->pro->id, 'code' => 'Q-M1', 'name' => 'Q', 'kind' => 'module', 'is_initial' => true]);
        $v = MenuVersion::create(['menu_id' => $menu->id, 'version' => 1, 'days' => 1, 'author_id' => $this->pro->id]);
        $this->actingAs($this->pro)->put("/menu-versions/{$v->id}", [
            'days' => 1,
            'items' => [
                ['day' => 1, 'meal_key' => 'colazione', 'food' => 'Yogurt', 'quantity' => '125', 'unit' => 'g', 'mode' => 'fixed'],
                ['day' => 1, 'meal_key' => 'pranzo', 'food' => 'Pasta', 'quantity' => '70', 'unit' => 'g', 'mode' => 'fixed'],
                ['day' => 1, 'meal_key' => 'cena', 'food' => 'Pesce', 'quantity' => '150', 'unit' => 'g', 'mode' => 'fixed'],
            ],
            'allowances' => [
                ['food' => 'Olio extravergine', 'quantity' => '10', 'unit' => 'g', 'portions' => '3', 'portion_label' => 'cucchiaini', 'meal_keys' => ['pranzo', 'cena'], 'note' => 'a crudo'],
            ],
        ])->assertSessionHasNoErrors();

        return (new PublishMenuVersion)($v->fresh());
    }

    private function issue(MenuVersion $v, array $allowances = []): void
    {
        $this->actingAs($this->pro)->post("/patients/{$this->patient->public_id}/visits", [
            'visited_at' => now('Europe/Rome')->toDateString(), 'weight_kg' => '70', 'idempotency_key' => (string) Str::uuid(),
            'next' => ['kind' => 'module', 'module_number' => 1, 'menu_version_id' => $v->id, 'planned_days' => 1, 'allowances' => $allowances],
        ])->assertSessionHasNoErrors();
    }

    private function meal(string $key): PrescribedMeal
    {
        return PrescribedMeal::where('meal_key', $key)->sole();
    }

    public function test_editor_requires_meals_and_matching_portions(): void
    {
        $menu = Menu::create(['owner_id' => $this->pro->id, 'code' => 'Q-M2', 'name' => 'Q', 'kind' => 'module']);
        $v = MenuVersion::create(['menu_id' => $menu->id, 'version' => 1, 'days' => 1, 'author_id' => $this->pro->id]);
        $this->actingAs($this->pro)->put("/menu-versions/{$v->id}", ['days' => 1, 'items' => [], 'allowances' => [
            ['food' => 'Olio', 'quantity' => '10', 'unit' => 'g', 'portions' => '3', 'meal_keys' => []],
        ]])->assertSessionHasErrors(['allowances.0.meal_keys', 'allowances.0.portion_label']);
    }

    public function test_snapshot_copies_allowance_with_personalization_and_new_version_keeps_it(): void
    {
        $v = $this->menu();
        $q = $v->allowances()->sole();
        $this->issue($v, [['allowance_id' => $q->id, 'quantity' => '15', 'portions' => '4,5']]);

        $snap = PrescribedMeal::first()->prescription->snapshot_json['allowances'][0];
        $this->assertSame(['Olio extravergine', '15', '4.5', 'cucchiaini', ['pranzo', 'cena'], true],
            [$snap['food'], $snap['quantity'], $snap['portions'], $snap['portion_label'], $snap['meal_keys'], $snap['personalized']]);

        $this->actingAs($this->pro)->post("/menus/{$v->menu_id}/versions")->assertRedirect();
        $this->assertSame(1, MenuVersion::where('status', 'draft')->sole()->allowances()->count());
    }

    public function test_lunch_requires_oil_declaration_breakfast_does_not(): void
    {
        $this->issue($this->menu());
        $lunch = $this->meal('pranzo');

        $this->actingAs($this->patientUser)->put("/me/meals/{$this->meal('colazione')->id}/log", ['status' => 'followed', 'quick' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->patientUser)->put("/me/meals/{$lunch->id}/log", ['status' => 'followed', 'quick' => true])->assertSessionHasErrors('allowances');
        $this->assertNull($lunch->fresh()->log);

        $ref = 'q'.$lunch->prescription->menuVersion->allowances()->sole()->id;
        $this->actingAs($this->patientUser)->put("/me/meals/{$lunch->id}/log", ['status' => 'followed', 'allowances' => [['ref' => $ref, 'amount' => '2']]])->assertSessionHasNoErrors();
        $this->assertSame([['ref' => $ref, 'amount' => '2']], $lunch->fresh()->log->allowances);
        // Saltare il pasto non richiede la dichiarazione.
        $this->actingAs($this->patientUser)->put("/me/meals/{$this->meal('cena')->id}/log", ['status' => 'skipped'])->assertSessionHasNoErrors();
    }

    public function test_print_shows_allowance_and_install_qr_and_install_page_is_public(): void
    {
        $this->issue($this->menu());
        $p = PrescribedMeal::first()->prescription;
        $this->actingAs($this->pro)->get("/prescrizioni/{$p->public_id}/stampa")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $html = view('print.prescription', \App\Http\Controllers\Pro\PrescriptionController::data($p))->render();
        $this->assertStringContainsString('Da distribuire nella giornata', $html);
        $this->assertStringContainsString('3 cucchiaini', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringContainsString("Inquadra per installare l'app", $html);
        auth()->logout();
        $this->get('/installa')->assertOk()->assertSee('Aggiungi alla schermata Home');
    }

    public function test_day_total_flags_over_limit_and_period_summary_counts_days(): void
    {
        $this->issue($this->menu());
        $lunch = $this->meal('pranzo');
        $dinner = $this->meal('cena');
        $ref = 'q'.$lunch->prescription->menuVersion->allowances()->sole()->id;

        $this->actingAs($this->patientUser)->put("/me/meals/{$lunch->id}/log", ['status' => 'followed', 'allowances' => [['ref' => $ref, 'amount' => '2']]]);
        $this->actingAs($this->patientUser)->get('/me/today')->assertInertia(fn ($p) => $p
            ->where('plan.allowances.0.used', 2)
            ->where('plan.allowances.0.over', false)
            ->where('plan.allowances.0.meals_declared', 1)
            ->where('plan.meals.1.allowances.0.measure', 'cucchiaini'));

        $this->actingAs($this->patientUser)->put("/me/meals/{$dinner->id}/log", ['status' => 'followed', 'allowances' => [['ref' => $ref, 'amount' => '1,5']]]);
        $this->actingAs($this->patientUser)->get('/me/today')->assertInertia(fn ($p) => $p
            ->where('plan.allowances.0.used', 3.5)
            ->where('plan.allowances.0.over', true));

        $s = app(AdherenceSummary::class)->forPeriod(Period::sole())['allowances'][0];
        $this->assertSame(['complete' => 1, 'within' => 0, 'over' => 1, 'incomplete' => 0], $s['days']);
        $this->assertSame(3.5, $s['average']);
        $this->assertSame(11.7, $s['average_unit']);
    }
}
