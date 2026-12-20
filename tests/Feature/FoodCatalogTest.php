<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\Menu;
use App\Models\MenuVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FoodCatalogTest extends TestCase
{
    use RefreshDatabase;

    private User $pro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pro = User::factory()->create(['role' => 'professional']);
    }

    public function test_list_create_rename_and_reject_duplicates(): void
    {
        $this->actingAs($this->pro)->get('/foods')->assertOk();
        $this->actingAs($this->pro)->post('/foods', ['name' => '  Pesce  ', 'default_unit' => 'g'])->assertSessionHasNoErrors();
        $this->assertSame('Pesce', Food::sole()->name);
        $this->actingAs($this->pro)->post('/foods', ['name' => 'pesce', 'default_unit' => 'g'])->assertSessionHasErrors('name');

        $food = Food::sole();
        $this->actingAs($this->pro)->patch("/foods/{$food->id}", ['name' => 'Pesce bianco', 'default_unit' => 'g'])->assertSessionHasNoErrors();
        $this->assertSame('Pesce bianco', $food->fresh()->name);
    }

    public function test_merge_moves_menu_references_and_drops_redundant_alternatives(): void
    {
        $good = Food::create(['owner_id' => $this->pro->id, 'name' => 'Pesce']);
        $dup = Food::create(['owner_id' => $this->pro->id, 'name' => 'pesce ']);
        $chicken = Food::create(['owner_id' => $this->pro->id, 'name' => 'Pollo']);
        $menu = Menu::create(['owner_id' => $this->pro->id, 'code' => 'F-1', 'name' => 'F', 'kind' => 'module']);
        $v = MenuVersion::create(['menu_id' => $menu->id, 'version' => 1, 'days' => 1, 'author_id' => $this->pro->id]);
        $a = $v->items()->create(['day' => 1, 'meal_key' => 'cena', 'food_id' => $dup->id, 'quantity' => 150, 'unit' => 'g', 'quantity_mode' => 'fixed']);
        $a->alternatives()->create(['position' => 0, 'food_id' => $chicken->id, 'quantity' => 150, 'unit' => 'g']);
        $b = $v->items()->create(['day' => 1, 'meal_key' => 'pranzo', 'food_id' => $chicken->id, 'quantity' => 100, 'unit' => 'g', 'quantity_mode' => 'fixed']);
        $b->alternatives()->create(['position' => 0, 'food_id' => $good->id, 'quantity' => 150, 'unit' => 'g']);
        $b->alternatives()->create(['position' => 1, 'food_id' => $dup->id, 'quantity' => 140, 'unit' => 'g']);

        $this->actingAs($this->pro)->post("/foods/{$dup->id}/merge", ['into_id' => $good->id])->assertSessionHasNoErrors();

        $this->assertNull(Food::find($dup->id));
        $this->assertSame($good->id, $a->fresh()->food_id);
        $this->assertSame([[$good->id, '150.00']], $b->alternatives()->get()->map(fn ($x) => [$x->food_id, $x->quantity])->all());
    }

    public function test_delete_only_unused_foods(): void
    {
        $used = Food::create(['owner_id' => $this->pro->id, 'name' => 'Pasta']);
        $unused = Food::create(['owner_id' => $this->pro->id, 'name' => 'Farro']);
        $menu = Menu::create(['owner_id' => $this->pro->id, 'code' => 'F-2', 'name' => 'F', 'kind' => 'module']);
        $v = MenuVersion::create(['menu_id' => $menu->id, 'version' => 1, 'days' => 1, 'author_id' => $this->pro->id]);
        $v->items()->create(['day' => 1, 'meal_key' => 'pranzo', 'food_id' => $used->id, 'quantity' => 70, 'unit' => 'g', 'quantity_mode' => 'fixed']);

        $this->actingAs($this->pro)->delete("/foods/{$used->id}")->assertSessionHasErrors('food');
        $this->actingAs($this->pro)->delete("/foods/{$unused->id}")->assertSessionHasNoErrors();
        $this->assertNotNull(Food::find($used->id));
        $this->assertNull(Food::find($unused->id));
    }

    public function test_patient_cannot_manage_foods(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'patient']))->get('/foods')->assertForbidden();
    }
}
