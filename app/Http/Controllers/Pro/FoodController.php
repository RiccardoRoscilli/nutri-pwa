<?php

namespace App\Http\Controllers\Pro;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\Food;
use App\Models\MenuItem;
use App\Models\MenuItemAlternative;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Elenco alimenti usato dall'editor dei menu (nomi suggeriti e unità predefinita).
 * Le prescrizioni conservano il nome nello snapshot: rinominare o unire non cambia i menu consegnati.
 */
class FoodController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('manage-menus');
        $q = trim((string) $request->query('q'));
        $foods = Food::where('owner_id', $request->user()->id)
            ->when($q !== '', fn ($w) => $w->where('name', 'like', "%$q%"))
            ->orderBy('name')->get();

        $ids = $foods->pluck('id');
        $items = MenuItem::whereIn('food_id', $ids)->join('menu_versions', 'menu_versions.id', '=', 'menu_items.menu_version_id')
            ->get(['menu_items.food_id', 'menu_versions.status', 'menu_versions.id as version_id']);
        $alts = MenuItemAlternative::whereIn('menu_item_alternatives.food_id', $ids)
            ->join('menu_items', 'menu_items.id', '=', 'menu_item_alternatives.menu_item_id')
            ->join('menu_versions', 'menu_versions.id', '=', 'menu_items.menu_version_id')
            ->get(['menu_item_alternatives.food_id', 'menu_versions.status', 'menu_versions.id as version_id']);
        $uses = $items->concat($alts)->groupBy('food_id');

        return Inertia::render('Pro/Foods/Index', [
            'foods' => $foods->map(function ($f) use ($uses) {
                $u = $uses->get($f->id, collect());

                return [
                    'id' => $f->id, 'name' => $f->name, 'default_unit' => $f->default_unit,
                    'uses' => $u->count(),
                    'versions' => $u->pluck('version_id')->unique()->count(),
                    'in_published' => $u->contains(fn ($x) => $x->status !== 'draft'),
                ];
            })->values(),
            'filters' => ['q' => $q],
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('manage-menus');
        $data = $this->validated($request);
        $food = Food::create($data + ['owner_id' => $request->user()->id]);
        Audit::log('food.created', $food);

        return back()->with('success', "Alimento «{$food->name}» aggiunto.");
    }

    public function update(Request $request, Food $food)
    {
        Gate::authorize('manage-food', $food);
        $data = $this->validated($request, $food);
        $old = $food->only(['name', 'default_unit']);
        $food->update($data);
        Audit::log('food.updated', $food, ['old' => $old, 'new' => $food->only(['name', 'default_unit'])]);

        return back()->with('success', 'Alimento aggiornato.');
    }

    /** Unisce un doppione nell'alimento scelto: i menu che lo usano passano al nome corretto. */
    public function merge(Request $request, Food $food)
    {
        Gate::authorize('manage-food', $food);
        $data = $request->validate(['into_id' => 'required|integer']);
        $into = Food::where('owner_id', $food->owner_id)->findOrFail($data['into_id']);
        if ($into->is($food)) {
            throw ValidationException::withMessages(['into_id' => 'Scegliere un alimento diverso.']);
        }

        DB::transaction(function () use ($food, $into) {
            MenuItem::where('food_id', $food->id)->update(['food_id' => $into->id]);
            MenuItemAlternative::where('food_id', $food->id)->update(['food_id' => $into->id]);
            // Dopo l'unione un'alternativa può coincidere con il principale o ripetersi: si tiene solo la prima.
            $alts = MenuItemAlternative::with('item')->where('food_id', $into->id)->orderBy('position')->orderBy('id')->get();
            $seen = [];
            foreach ($alts as $a) {
                $key = $a->menu_item_id;
                if ($a->item->food_id === $into->id || isset($seen[$key])) {
                    $a->delete();
                } else {
                    $seen[$key] = true;
                }
            }
            Audit::log('food.merged', $into, ['from' => $food->only(['id', 'name'])]);
            $food->delete();
        });

        return back()->with('success', "«{$food->name}» unito a «{$into->name}».");
    }

    public function destroy(Food $food)
    {
        Gate::authorize('manage-food', $food);
        $used = MenuItem::where('food_id', $food->id)->exists() || MenuItemAlternative::where('food_id', $food->id)->exists();
        if ($used) {
            throw ValidationException::withMessages(['food' => "«{$food->name}» è usato in un menu: unirlo a un altro alimento invece di eliminarlo."]);
        }
        Audit::log('food.deleted', $food, ['name' => $food->name]);
        $food->delete();

        return back()->with('success', 'Alimento eliminato.');
    }

    private function validated(Request $request, ?Food $food = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'default_unit' => 'required|string|max:20',
        ]);
        $data['name'] = trim(preg_replace('/\s+/', ' ', $data['name']));
        $clash = Food::where('owner_id', $food?->owner_id ?? $request->user()->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])
            ->when($food, fn ($q) => $q->whereKeyNot($food->id))->first();
        if ($clash) {
            throw ValidationException::withMessages(['name' => "Esiste già «{$clash->name}»: per i doppioni usa «Unisci»."]);
        }

        return $data;
    }
}
