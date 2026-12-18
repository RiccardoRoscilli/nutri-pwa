<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\Menu;
use App\Models\MenuVersion;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Ogni nutrizionista ha il proprio catalogo menu e il proprio elenco alimenti. */
class ProfessionalIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_menus_and_foods_are_private_to_each_professional(): void
    {
        $a = User::factory()->create(['role' => 'professional']);
        $b = User::factory()->create(['role' => 'professional']);
        $menu = Menu::create(['owner_id' => $a->id, 'code' => 'M1', 'name' => 'Menu A', 'kind' => 'module']);
        $v = MenuVersion::create(['menu_id' => $menu->id, 'version' => 1, 'days' => 1, 'author_id' => $a->id]);
        $food = Food::create(['owner_id' => $a->id, 'name' => 'Pesce']);

        $this->actingAs($b)->get('/menus')->assertInertia(fn (AssertableInertia $p) => $p->has('menus', 0));
        $this->actingAs($b)->get('/foods')->assertInertia(fn (AssertableInertia $p) => $p->has('foods', 0));
        $this->actingAs($b)->get("/menu-versions/{$v->id}")->assertForbidden();
        $this->actingAs($b)->put("/menu-versions/{$v->id}", ['days' => 1, 'items' => []])->assertForbidden();
        $this->actingAs($b)->post("/menu-versions/{$v->id}/publish")->assertForbidden();
        $this->actingAs($b)->post("/menus/{$menu->id}/versions")->assertForbidden();
        $this->actingAs($b)->patch("/foods/{$food->id}", ['name' => 'X', 'default_unit' => 'g'])->assertForbidden();
        $this->actingAs($b)->delete("/foods/{$food->id}")->assertForbidden();

        // Stessa sigla e stesso alimento sono ammessi a professionisti diversi.
        $this->actingAs($b)->post('/menus', ['code' => 'M1', 'name' => 'Menu B', 'kind' => 'module', 'days' => 1])->assertSessionHasNoErrors();
        $this->actingAs($b)->post('/foods', ['name' => 'Pesce', 'default_unit' => 'g'])->assertSessionHasNoErrors();
        $this->assertSame(2, Food::where('name', 'Pesce')->count());
        $this->assertSame($b->id, Menu::where('name', 'Menu B')->value('owner_id'));

        // Al controllo B non può consegnare il menu di A.
        $v->update(['status' => 'published']);
        $patient = Patient::create(['first_name' => 'P', 'last_name' => 'B', 'owner_id' => $b->id]);
        $this->actingAs($b)->get("/patients/{$patient->public_id}/visits/create")
            ->assertInertia(fn (AssertableInertia $p) => $p->has('menuVersions', 0));
        $this->actingAs($b)->post("/patients/{$patient->public_id}/visits", [
            'visit_date' => now()->toDateString(), 'weight_kg' => '70', 'idempotency_key' => 'k-iso',
            'next' => ['kind' => 'module', 'module_number' => 1, 'menu_version_id' => $v->id],
        ])->assertSessionHasErrors('next.menu_version_id');
    }

    public function test_command_creates_professional_with_empty_catalog(): void
    {
        $this->artisan('professionista:crea', ['email' => 'Maria.Rossi@example.test', '--nome' => 'Dott.ssa Maria Rossi'])
            ->expectsQuestion('Password (almeno 12 caratteri)', 'una-password-lunga')
            ->expectsQuestion('Ripeti la password', 'una-password-lunga')
            ->assertSuccessful();
        $u = User::where('email', 'maria.rossi@example.test')->sole();
        $this->assertTrue($u->isProfessional());
        $this->assertSame(0, Menu::where('owner_id', $u->id)->count());

        $this->artisan('professionista:crea', ['email' => 'maria.rossi@example.test', '--nome' => 'Doppione'])->assertFailed();
        $this->artisan('professionista:crea', ['email' => 'corta@example.test', '--nome' => 'X'])
            ->expectsQuestion('Password (almeno 12 caratteri)', 'corta')->assertFailed();
    }
}
