<?php

namespace Tests\Feature;

use App\Domain\Nutrition\PublishMenuVersion;
use App\Models\Food;
use App\Models\GoalAssignment;
use App\Models\HydrationLog;
use App\Models\MealLog;
use App\Models\Menu;
use App\Models\MenuVersion;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\PatientInvitation;
use App\Models\PrescribedMeal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PatientPortalTest extends TestCase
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
        $menu = Menu::create(['owner_id' => $this->pro->id, 'code' => 'P-M1', 'name' => 'P', 'kind' => 'module', 'is_initial' => true]);
        $v = MenuVersion::create(['menu_id' => $menu->id, 'version' => 1, 'days' => 1, 'author_id' => $this->pro->id]);
        $v->items()->create(['day' => 1, 'meal_key' => 'merenda', 'food_id' => Food::create(['owner_id' => $this->pro->id, 'name' => 'Yogurt'])->id, 'quantity' => 125, 'unit' => 'g', 'quantity_mode' => 'fixed']);
        $v->items()->create(['day' => 1, 'meal_key' => 'pranzo', 'food_id' => Food::create(['owner_id' => $this->pro->id, 'name' => 'Pasta'])->id, 'quantity' => 70, 'unit' => 'g', 'quantity_mode' => 'fixed']);
        (new PublishMenuVersion)($v->fresh());
        $this->actingAs($this->pro)->post("/patients/{$this->patient->public_id}/visits", [
            'visited_at' => now('Europe/Rome')->toDateString(), 'weight_kg' => '70', 'idempotency_key' => 'k1',
            'next' => ['kind' => 'module', 'module_number' => 1, 'menu_version_id' => $v->id, 'planned_days' => 3],
        ])->assertSessionHasNoErrors();
        auth()->logout();

        $this->patientUser = User::factory()->create(['role' => 'patient']);
        PatientAccount::create(['patient_id' => $this->patient->id, 'user_id' => $this->patientUser->id, 'status' => 'active']);
    }

    private function todayMeal(string $key = 'merenda'): PrescribedMeal
    {
        return PrescribedMeal::where('meal_key', $key)->whereDate('local_date', now('Europe/Rome')->toDateString())->sole();
    }

    public function test_today_dashboard_shows_meals_goals_and_only_prescribed_content(): void
    {
        GoalAssignment::create(['patient_id' => $this->patient->id, 'type' => 'hydration', 'target' => 1500, 'unit' => 'ml', 'effective_from' => now()->subDay()->toDateString(), 'author_id' => $this->pro->id]);
        $this->patient->profile()->create(['notes' => 'NOTA-INTERNA-SEGRETA']);

        $this->actingAs($this->patientUser)->get('/me/today')->assertOk()
            ->assertDontSee('NOTA-INTERNA-SEGRETA')
            ->assertInertia(fn ($p) => $p->component('Portal/Today')
                ->has('plan.meals', 2)
                ->where('plan.meals.0.label', 'Pranzo')
                ->where('plan.goals.total', 3)
                ->where('plan.goals.done', 0)
                ->where('plan.program.module_number', 1)
                ->where('plan.hydration.target_ml', 1500));
    }

    public function test_quick_check_records_once_and_details_allow_modify_and_undo(): void
    {
        $meal = $this->todayMeal();
        $this->actingAs($this->patientUser)->put("/me/meals/{$meal->id}/log", ['status' => 'followed', 'quick' => true]);
        $this->actingAs($this->patientUser)->put("/me/meals/{$meal->id}/log", ['status' => 'followed', 'quick' => true]);
        $this->assertSame(1, MealLog::count());
        $this->assertSame(1, MealLog::sole()->version);

        // Modifica: senza descrizione → errore
        $this->actingAs($this->patientUser)->put("/me/meals/{$meal->id}/log", ['status' => 'modified', 'version' => 1])->assertSessionHasErrors('note');
        $this->actingAs($this->patientUser)->put("/me/meals/{$meal->id}/log", [
            'status' => 'modified', 'version' => 1,
            'deviations' => [['kind' => 'substituted', 'item_ref' => 'Yogurt', 'actual_food' => 'Kefir', 'quantity' => '150', 'unit' => 'g']],
        ])->assertSessionHasNoErrors();
        $this->assertSame('modified', MealLog::sole()->status);
        // Versione obsoleta → 409
        $this->actingAs($this->patientUser)->put("/me/meals/{$meal->id}/log", ['status' => 'skipped', 'version' => 1])->assertStatus(409);
        // La prescrizione non cambia
        $this->assertSame('125', (string) (int) $meal->fresh()->snapshot[0]['quantity']);

        $this->actingAs($this->patientUser)->delete("/me/meals/{$meal->id}/log");
        $this->assertNotNull(MealLog::sole()->voided_at);
        $this->assertSame(3, MealLog::sole()->revisions()->count());
        $this->actingAs($this->patientUser)->get('/me/today')->assertInertia(fn ($p) => $p->where('plan.meals.1.status', 'pending'));
    }

    public function test_skipped_meal_counts_for_diary_goal(): void
    {
        $meal = $this->todayMeal('pranzo');
        $this->actingAs($this->patientUser)->put("/me/meals/{$meal->id}/log", ['status' => 'skipped'])->assertSessionHasNoErrors();
        $this->actingAs($this->patientUser)->get('/me/today')->assertInertia(fn ($p) => $p->where('plan.goals.done', 1)->where('plan.goals.total', 2));
    }

    public function test_hydration_add_idempotent_and_void(): void
    {
        $key = (string) Str::uuid();
        $this->actingAs($this->patientUser)->post('/me/hydration', ['amount_ml' => 250, 'idempotency_key' => $key]);
        $this->actingAs($this->patientUser)->post('/me/hydration', ['amount_ml' => 250, 'idempotency_key' => $key]);
        $this->actingAs($this->patientUser)->post('/me/hydration', ['amount_ml' => 500, 'idempotency_key' => (string) Str::uuid()]);
        $this->assertSame(2, HydrationLog::count());
        $this->actingAs($this->patientUser)->delete('/me/hydration/'.HydrationLog::first()->id);
        $this->actingAs($this->patientUser)->get('/me/today')->assertInertia(fn ($p) => $p->where('plan.hydration.total_ml', 500)->where('plan.hydration.target_ml', null));
    }

    public function test_patient_cannot_access_other_patient_data_or_professional_area(): void
    {
        $other = Patient::create(['first_name' => 'B', 'last_name' => 'B', 'owner_id' => $this->pro->id]);
        $otherUser = User::factory()->create(['role' => 'patient']);
        PatientAccount::create(['patient_id' => $other->id, 'user_id' => $otherUser->id, 'status' => 'active']);
        $meal = $this->todayMeal();
        $this->actingAs($otherUser)->put("/me/meals/{$meal->id}/log", ['status' => 'followed'])->assertNotFound();
        $this->actingAs($otherUser)->get('/me/today')->assertInertia(fn ($p) => $p->has('plan.meals', 0));
        $this->actingAs($otherUser)->get("/patients/{$this->patient->public_id}")->assertForbidden();
        $p = \App\Models\Prescription::sole();
        $this->actingAs($otherUser)->get("/prescrizioni/{$p->public_id}/stampa")->assertNotFound();
        $this->actingAs($this->patientUser)->get("/prescrizioni/{$p->public_id}/stampa")->assertOk();
    }

    public function test_future_meals_cannot_be_logged(): void
    {
        $future = PrescribedMeal::whereDate('local_date', now('Europe/Rome')->addDay()->toDateString())->first();
        $this->actingAs($this->patientUser)->put("/me/meals/{$future->id}/log", ['status' => 'followed'])->assertSessionHasErrors('meal');
    }

    public function test_invitation_is_single_use_and_revocation_blocks_access(): void
    {
        $p2 = Patient::create(['first_name' => 'Nuovo', 'last_name' => 'Paziente', 'owner_id' => $this->pro->id]);
        $res = $this->actingAs($this->pro)->post("/patients/{$p2->public_id}/invitations");
        $url = session('result')['invite_url'];
        auth()->logout();
        $token = Str::afterLast($url, '/');
        $this->get("/invito/$token")->assertOk();
        $this->post("/invito/$token", ['email' => 'nuovo@example.test', 'password' => 'abcdef12345', 'password_confirmation' => 'abcdef12345'])->assertRedirect('/me/today');
        auth()->logout();
        $this->get("/invito/$token")->assertNotFound();
        $this->assertNotNull(PatientInvitation::sole()->used_at);

        $user = User::where('email', 'nuovo@example.test')->sole();
        $this->actingAs($this->pro)->delete("/patients/{$p2->public_id}/account");
        $this->actingAs($user)->get('/me/today')->assertForbidden();
    }

    public function test_patient_event_report_reaches_professional(): void
    {
        $this->actingAs($this->patientUser)->post('/me/events', ['kind' => 'gita', 'starts_on' => now()->addDays(3)->toDateString(), 'ends_on' => now()->addDays(5)->toDateString(), 'note' => 'Gita scolastica'])->assertSessionHasNoErrors();
        $this->actingAs($this->pro)->get('/home')->assertInertia(fn ($p) => $p->has('pendingEvents', 1));
    }

    public function test_portal_pages_render(): void
    {
        foreach (['/me/today', '/me/diet', '/me/diet?date=2020-01-01', '/me/progress', '/me/profile'] as $url) {
            $this->actingAs($this->patientUser)->get($url)->assertOk();
        }
        $this->actingAs($this->patientUser)->post('/me/weights', ['weight_kg' => '69,5'])->assertSessionHasNoErrors();
        $this->actingAs($this->patientUser)->get('/me/progress')->assertInertia(fn ($p) => $p->has('home', 1)->has('studio', 1));
    }
}
