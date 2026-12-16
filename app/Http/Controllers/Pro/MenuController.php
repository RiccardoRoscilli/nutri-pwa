<?php

namespace App\Http\Controllers\Pro;

use App\Domain\Audit\Audit;
use App\Domain\Nutrition\DuplicateMenuVersion;
use App\Domain\Nutrition\MealKeys;
use App\Domain\Nutrition\PublishMenuVersion;
use App\Http\Controllers\Controller;
use App\Models\Food;
use App\Models\Menu;
use App\Models\MenuVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Catalogo menu: modello standard → versioni (bozza/pubblicata/archiviata). */
class MenuController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('manage-menus');
        $q = trim((string) $request->query('q'));
        $kind = $request->query('kind');
        $menus = Menu::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('code', 'like', "%$q%")->orWhere('name', 'like', "%$q%")))
            ->when(in_array($kind, ['module', 'off_program', 'subsequent'], true), fn ($w) => $w->where('kind', $kind))
            ->with('versions')
            ->orderByDesc('is_initial')->orderBy('code')->get()
            ->map(fn ($m) => [
                'id' => $m->id, 'code' => $m->code, 'name' => $m->name, 'kind' => $m->kind, 'is_initial' => $m->is_initial,
                'status' => $m->status, 'description' => $m->description,
                'versions' => $m->versions->map(fn ($v) => ['id' => $v->id, 'version' => $v->version, 'status' => $v->status, 'published_at' => $v->published_at?->toIso8601String()]),
            ]);

        return Inertia::render('Pro/Menus/Index', ['menus' => $menus, 'filters' => ['q' => $q, 'kind' => $kind]]);
    }

    public function store(Request $request)
    {
        Gate::authorize('manage-menus');
        $data = $request->validate([
            'code' => 'required|string|max:30|unique:menus,code',
            'name' => 'required|string|max:255',
            'kind' => 'required|in:module,off_program,subsequent',
            'is_initial' => 'boolean',
            'description' => 'nullable|string|max:2000',
            'days' => 'required|integer|between:1,14',
        ]);
        $version = DB::transaction(function () use ($data, $request) {
            $menu = Menu::create(collect($data)->except('days')->all() + ['status' => 'draft']);
            Audit::log('menu.created', $menu);

            return MenuVersion::create(['menu_id' => $menu->id, 'version' => 1, 'days' => $data['days'], 'author_id' => $request->user()->id]);
        });

        return redirect()->route('menu-versions.edit', $version);
    }

    public function edit(MenuVersion $version)
    {
        Gate::authorize('manage-menus');
        $version->load('menu', 'items.food');

        return Inertia::render('Pro/Menus/Edit', [
            'version' => [
                'id' => $version->id, 'version' => $version->version, 'status' => $version->status, 'days' => $version->days,
                'notes' => $version->notes, 'published_at' => $version->published_at?->toIso8601String(),
                'menu' => $version->menu->only(['id', 'code', 'name', 'kind', 'is_initial', 'description']),
                'items' => $version->items->map(fn ($i) => [
                    'id' => $i->id, 'day' => $i->day, 'meal_key' => $i->meal_key, 'food' => $i->food?->name,
                    'quantity' => $i->quantity !== null ? rtrim(rtrim((string) $i->quantity, '0'), '.') : null,
                    'unit' => $i->unit, 'mode' => $i->quantity_mode, 'note' => $i->note,
                ]),
            ],
            'mealKeys' => collect(MealKeys::ALL)->map(fn ($v, $k) => ['key' => $k, 'label' => $v['label']])->values(),
            'foods' => Food::orderBy('name')->pluck('name'),
        ]);
    }

    public function update(Request $request, MenuVersion $version)
    {
        Gate::authorize('manage-menus');
        abort_unless($version->status === 'draft', 409, 'Le versioni pubblicate non sono modificabili: creare una nuova versione.');
        $data = $request->validate([
            'days' => 'required|integer|between:1,14',
            'notes' => 'nullable|string|max:5000',
            'items' => 'array|max:600',
            'items.*.day' => 'required|integer|min:1|lte:days',
            'items.*.meal_key' => ['required', Rule::in(MealKeys::keys())],
            'items.*.food' => 'required_unless:items.*.mode,text|nullable|string|max:120',
            'items.*.quantity' => ['nullable', 'required_if:items.*.mode,fixed', 'regex:/^\d{1,5}([.,]\d{1,2})?$/'],
            'items.*.unit' => 'nullable|string|max:20',
            'items.*.mode' => 'required|in:fixed,free,text',
            'items.*.note' => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($version, $data) {
            $version->update(['days' => $data['days'], 'notes' => $data['notes'] ?? null]);
            $version->items()->delete(); // bozza: sostituzione integrale
            foreach ($data['items'] ?? [] as $pos => $it) {
                $food = filled($it['food'] ?? null) ? Food::firstOrCreate(['name' => trim($it['food'])], ['default_unit' => $it['unit'] ?? 'g']) : null;
                $version->items()->create([
                    'day' => $it['day'], 'meal_key' => $it['meal_key'], 'position' => $pos, 'food_id' => $food?->id,
                    'quantity' => filled($it['quantity'] ?? null) ? str_replace(',', '.', $it['quantity']) : null,
                    'unit' => $it['unit'] ?? null, 'quantity_mode' => $it['mode'], 'note' => $it['note'] ?? null,
                ]);
            }
            Audit::log('menu_version.updated', $version);
        });

        return back()->with('success', 'Bozza salvata.');
    }

    public function publish(MenuVersion $version, PublishMenuVersion $publish)
    {
        Gate::authorize('manage-menus');
        $publish($version);

        return back()->with('success', 'Versione pubblicata.');
    }

    public function newVersion(Request $request, Menu $menu, DuplicateMenuVersion $duplicate)
    {
        Gate::authorize('manage-menus');
        $draft = $menu->versions()->where('status', 'draft')->first();
        if ($draft) {
            return redirect()->route('menu-versions.edit', $draft)->with('error', 'Esiste già una bozza per questo menu.');
        }
        $source = $menu->versions()->first();
        $copy = $duplicate($source, $menu, $request->user());

        return redirect()->route('menu-versions.edit', $copy)->with('success', 'Nuova versione in bozza creata.');
    }

    public function duplicate(Request $request, MenuVersion $version, DuplicateMenuVersion $duplicate)
    {
        Gate::authorize('manage-menus');
        $data = $request->validate([
            'code' => 'required|string|max:30|unique:menus,code',
            'name' => 'required|string|max:255',
        ]);
        $menu = Menu::create($data + ['kind' => $version->menu->kind, 'is_initial' => false, 'status' => 'draft', 'description' => $version->menu->description]);
        $copy = $duplicate($version, $menu, $request->user());

        return redirect()->route('menu-versions.edit', $copy)->with('success', 'Schema duplicato.');
    }

    public function archive(Menu $menu)
    {
        Gate::authorize('manage-menus');
        $menu->update(['status' => 'archived']);
        Audit::log('menu.archived', $menu);

        return back()->with('success', 'Menu archiviato: le prescrizioni consegnate restano invariate.');
    }
}
