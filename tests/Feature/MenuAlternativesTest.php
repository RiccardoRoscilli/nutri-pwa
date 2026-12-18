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

/** Alternative autorizzate: catalogo → personalizzazione per paziente → scelta nel portale → aderenza. */
class MenuAlternativesTest extends TestCase
{
    use RefreshDatabase;

    private User $pro;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pro = User::factory()->create(['role' => 'professional']);
        $this->patient = Patient::create(['first_name' => 'Anna', 'last_name' => 'Prova', 'owner_id' => $this->pro->id]);
    }

    /** Bozza salvata dall'editor: cena con Pesce 150 g, alternative Pollo 150 g e Legumi a quantità libera. */
    private function draftWithAlternatives(): MenuVersion
    {
        $menu = Menu::create(['owner_id' => $this->pro->id, 'code' => 'A-M1', 'name' => 'Alt', 'kind' => 'module', 'is_initial' => true]);
        $v = MenuVersion::create(['menu_id' => $menu->id, 'version' => 1, 'days' => 1, 'author_id' => $this->pro->id]);
        $this->actingAs($this->pro)->put("/menu-versions/{$v->id}", [
            'days' => 1,
            'items' => [
                ['day' => 1, 'meal_key' => 'cena', 'food' => 'Pesce', 'quantity' => '150', 'unit' => 'g', 'mode' => 'fixed', 'alternatives' => [
                    ['food' => 'Pollo', 'quantity' => '150', 'unit' => 'g', 'mode' => 'fixed'],
                    ['food' => 'Legumi', 'mode' => 'free', 'note' => 'lessati'],
                ]],
                ['day' => 1, 'meal_key' => 'pranzo', 'food' => 'Pasta', 'quantity' => '70', 'unit' => 'g', 'mode' => 'fixed'],
            ],
        ])->assertSessionHasNoErrors();

        return $v->fresh();
    }

    private function issue(MenuVersion $v, array $overrides = []): void
    {
        $this->actingAs($this->pro)->post("/patients/{$this->patient->public_id}/visits", [
            'visited_at' => now('Europe/Rome')->toDateString(), 'weight_kg' => '70', 'idempotency_key' => (string) Str::uuid(),
            'next' => ['kind' => 'module', 'module_number' => 1, 'menu_version_id' => $v->id, 'planned_days' => 1, 'overrides' => $overrides],
        ])->assertSessionHasNoErrors();
    }

    private function cena(): PrescribedMeal
    {
        return PrescribedMeal::where('meal_key', 'cena')->sole();
    }

    private function patientUser(): User
    {
        $u = User::factory()->create(['role' => 'patient']);
        PatientAccount::create(['patient_id' => $this->patient->id, 'user_id' => $u->id, 'status' => 'active']);

        return $u;
    }

    public function test_editor_saves_alternatives_and_new_version_copies_them(): void
    {
        $v = $this->draftWithAlternatives();
        $item = $v->items()->where('meal_key', 'cena')->sole();
        $this->assertSame(['Pollo', 'Legumi'], $item->alternatives->map(fn ($a) => $a->food->name)->all());
        $this->assertSame('free', $item->alternatives[1]->quantity_mode);
        $this->assertNull($item->alternatives[1]->quantity);

        (new PublishMenuVersion)($v);
        $this->actingAs($this->pro)->post("/menus/{$v->menu_id}/versions")->assertRedirect();
        $draft = MenuVersion::where('menu_id', $v->menu_id)->where('status', 'draft')->sole();
        $this->assertSame(2, $draft->items()->where('meal_key', 'cena')->sole()->alternatives()->count());
    }

    public function test_editor_rejects_duplicate_alternative_and_missing_quantity(): void
    {
        $menu = Menu::create(['owner_id' => $this->pro->id, 'code' => 'A-M2', 'name' => 'Alt', 'kind' => 'module']);
        $v = MenuVersion::create(['menu_id' => $menu->id, 'version' => 1, 'days' => 1, 'author_id' => $this->pro->id]);
        $item = ['day' => 1, 'meal_key' => 'cena', 'food' => 'Pesce', 'quantity' => '150', 'unit' => 'g', 'mode' => 'fixed'];

        $this->actingAs($this->pro)->put("/menu-versions/{$v->id}", ['days' => 1, 'items' => [
            $item + ['alternatives' => [['food' => 'pesce', 'quantity' => '150', 'unit' => 'g', 'mode' => 'fixed']]],
        ]])->assertSessionHasErrors('items.0.alternatives');
        $this->actingAs($this->pro)->put("/menu-versions/{$v->id}", ['days' => 1, 'items' => [
            $item + ['alternatives' => [['food' => 'Pollo', 'unit' => 'g', 'mode' => 'fixed']]],
        ]])->assertSessionHasErrors('items.0.alternatives.0.quantity');
    }

    public function test_prescription_snapshot_keeps_catalog_alternatives(): void
    {
        $v = (new PublishMenuVersion)($this->draftWithAlternatives());
        $this->issue($v);

        $cena = $this->cena()->snapshot[0];
        $this->assertSame('Pesce', $cena['food']);
        $this->assertFalse($cena['personalized']);
        $this->assertSame([['Pollo', '150', 'fixed'], ['Legumi', null, 'free']], array_map(fn ($a) => [$a['food'], $a['quantity'], $a['mode']], $cena['alternatives']));
    }

    public function test_patient_personalization_removes_adds_and_replaces(): void
    {
        $v = (new PublishMenuVersion)($this->draftWithAlternatives());
        $item = $v->items()->where('meal_key', 'cena')->sole();
        // Allergia al pesce: principale sostituito con Pollo, tolti i Legumi, aggiunto Tacchino 120 g.
        $this->issue($v, [[
            'menu_item_id' => $item->id, 'food' => 'Pollo', 'quantity' => '140',
            'alternatives' => [['food' => 'Tacchino', 'quantity' => '120', 'unit' => 'g', 'mode' => 'fixed']],
        ]]);

        $cena = $this->cena()->snapshot[0];
        $this->assertSame('Pollo', $cena['food']);
        $this->assertSame('Pesce', $cena['standard_food']);
        $this->assertSame('140', $cena['quantity']);
        $this->assertTrue($cena['personalized']);
        $this->assertCount(1, $cena['alternatives']);
        $this->assertSame(['Tacchino', '120', true], [$cena['alternatives'][0]['food'], $cena['alternatives'][0]['quantity'], $cena['alternatives'][0]['added']]);
        // Il catalogo non cambia.
        $this->assertSame(2, $item->alternatives()->count());
    }

    public function test_patient_chooses_alternative_and_it_counts_as_followed(): void
    {
        $v = (new PublishMenuVersion)($this->draftWithAlternatives());
        $this->issue($v);
        $meal = $this->cena();
        $ref = $meal->snapshot[0]['ref'];
        $user = $this->patientUser();

        $this->actingAs($user)->put("/me/meals/{$meal->id}/log", ['status' => 'followed', 'choices' => [['ref' => $ref, 'food' => 'Agnello']]])
            ->assertSessionHasErrors('choices');

        $this->actingAs($user)->put("/me/meals/{$meal->id}/log", ['status' => 'followed', 'choices' => [['ref' => $ref, 'food' => 'pollo']]])
            ->assertSessionHasNoErrors();
        $log = $meal->fresh()->log;
        $this->assertSame('followed', $log->status);
        $this->assertSame([['ref' => $ref, 'food' => 'Pollo']], $log->choices);
        $this->assertSame([['ref' => $ref, 'food' => 'Pollo']], $log->revisions()->latest('id')->first()->data['choices']);

        $this->actingAs($user)->get('/me/today')->assertInertia(fn ($p) => $p
            ->where('plan.meals.1.items.0.alternatives.0.food', 'Pollo')
            ->where('plan.meals.1.log.choices.0.food', 'Pollo'));

        $summary = app(AdherenceSummary::class)->forPeriod(Period::sole());
        $this->assertSame(1, $summary['followed']);
        $this->assertSame([['meal_key' => 'cena', 'food' => 'Pesce', 'total' => 1, 'choices' => ['Pesce' => 0, 'Pollo' => 1]]], $summary['alternatives']);
    }
}
