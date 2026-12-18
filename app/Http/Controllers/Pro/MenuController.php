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
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Catalogo menu: modello standard → versioni (bozza/pubblicata/archiviata). */
class MenuController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('manage-menus');
        $q = trim((string) $request->query('q'));
        $kind = $request->query('kind');
        $menus = Menu::where('owner_id', $request->user()->id)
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
            'code' => ['required', 'string', 'max:30', Rule::unique('menus', 'code')->where('owner_id', $request->user()->id)],
            'name' => 'required|string|max:255',
            'kind' => 'required|in:module,off_program,subsequent',
            'is_initial' => 'boolean',
            'description' => 'nullable|string|max:2000',
            'days' => 'required|integer|between:1,14',
        ]);
        $version = DB::transaction(function () use ($data, $request) {
            $menu = Menu::create(collect($data)->except('days')->all() + ['status' => 'draft', 'owner_id' => $request->user()->id]);
            Audit::log('menu.created', $menu);

            return MenuVersion::create(['menu_id' => $menu->id, 'version' => 1, 'days' => $data['days'], 'author_id' => $request->user()->id]);
        });

        return redirect()->route('menu-versions.edit', $version);
    }

    public function edit(Request $request, MenuVersion $version)
    {
        Gate::authorize('manage-menu', $version->menu);
        $version->load('menu', 'items.food', 'items.alternatives.food', 'allowances.food');

        return Inertia::render('Pro/Menus/Edit', [
            'version' => [
                'id' => $version->id, 'version' => $version->version, 'status' => $version->status, 'days' => $version->days,
                'notes' => $version->notes, 'published_at' => $version->published_at?->toIso8601String(),
                'menu' => $version->menu->only(['id', 'code', 'name', 'kind', 'is_initial', 'description']),
                'items' => $version->items->map(fn ($i) => [
                    'id' => $i->id, 'day' => $i->day, 'meal_key' => $i->meal_key, 'food' => $i->food?->name,
                    'quantity' => $i->quantity !== null ? rtrim(rtrim((string) $i->quantity, '0'), '.') : null,
                    'unit' => $i->unit, 'mode' => $i->quantity_mode, 'note' => $i->note,
                    'alternatives' => $i->alternatives->map(fn ($a) => [
                        'food' => $a->food->name,
                        'quantity' => $a->quantity !== null ? rtrim(rtrim((string) $a->quantity, '0'), '.') : null,
                        'unit' => $a->unit, 'mode' => $a->quantity_mode, 'note' => $a->note,
                    ])->values(),
                ]),
                'allowances' => $version->allowances->map(fn ($q) => [
                    'food' => $q->food->name, 'quantity' => self::plain($q->quantity), 'unit' => $q->unit,
                    'portions' => self::plain($q->portions), 'portion_label' => $q->portion_label,
                    'meal_keys' => $q->meal_keys, 'note' => $q->note,
                ])->values(),
            ],
            'mealKeys' => collect(MealKeys::ALL)->map(fn ($v, $k) => ['key' => $k, 'label' => $v['label']])->values(),
            'foods' => Food::where('owner_id', $request->user()->id)->orderBy('name')->pluck('name'),
        ]);
    }

    public function update(Request $request, MenuVersion $version)
    {
        Gate::authorize('manage-menu', $version->menu);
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
            'items.*.alternatives' => 'array|max:10',
            'items.*.alternatives.*.food' => 'required|string|max:120',
            'items.*.alternatives.*.mode' => 'required|in:fixed,free',
            'items.*.alternatives.*.quantity' => ['nullable', 'regex:/^\d{1,5}([.,]\d{1,2})?$/'],
            'items.*.alternatives.*.unit' => 'nullable|string|max:20',
            'items.*.alternatives.*.note' => 'nullable|string|max:500',
            'allowances' => 'array|max:10',
            'allowances.*.food' => 'required|string|max:120|distinct:ignore_case',
            'allowances.*.quantity' => ['required', 'regex:/^\d{1,5}([.,]\d{1,2})?$/'],
            'allowances.*.unit' => 'required|string|max:20',
            'allowances.*.portions' => ['nullable', 'required_with:allowances.*.portion_label', 'regex:/^\d{1,3}([.,]\d{1,2})?$/'],
            'allowances.*.portion_label' => 'nullable|required_with:allowances.*.portions|string|max:40',
            'allowances.*.meal_keys' => 'required|array|min:1',
            'allowances.*.meal_keys.*' => [Rule::in(MealKeys::keys())],
            'allowances.*.note' => 'nullable|string|max:500',
        ], [
            'items.*.alternatives.*.food.required' => 'Indicare l\'alimento di ogni alternativa.',
            'allowances.*.food.required' => 'Indicare l\'alimento della quota giornaliera.',
            'allowances.*.food.distinct' => 'Ogni alimento può avere una sola quota giornaliera.',
            'allowances.*.quantity.required' => 'Indicare il limite giornaliero.',
            'allowances.*.meal_keys.required' => 'Scegliere in quali pasti il paziente indica quanto ha usato.',
            'allowances.*.portions.required_with' => 'Indicare quante misure corrispondono al limite.',
            'allowances.*.portion_label.required_with' => 'Indicare la misura (es. cucchiaini).',
        ]);
        foreach ($data['items'] ?? [] as $i => $it) {
            $names = [];
            foreach ($it['alternatives'] ?? [] as $j => $a) {
                if ($a['mode'] === 'fixed' && blank($a['quantity'] ?? null)) {
                    throw ValidationException::withMessages(["items.$i.alternatives.$j.quantity" => "Indicare la quantità dell'alternativa {$a['food']}."]);
                }
                $names[] = mb_strtolower(trim($a['food']));
            }
            $names[] = mb_strtolower(trim($it['food'] ?? ''));
            if (count($names) !== count(array_unique($names))) {
                throw ValidationException::withMessages(["items.$i.alternatives" => 'Le alternative di '.($it['food'] ?? 'un alimento').' devono essere alimenti diversi tra loro e dal principale.']);
            }
        }

        $owner = $version->menu->owner_id;
        DB::transaction(function () use ($version, $data, $owner) {
            $version->update(['days' => $data['days'], 'notes' => $data['notes'] ?? null]);
            $version->items()->delete(); // bozza: sostituzione integrale
            foreach ($data['items'] ?? [] as $pos => $it) {
                $food = filled($it['food'] ?? null) ? Food::firstOrCreate(['owner_id' => $owner, 'name' => trim($it['food'])], ['default_unit' => $it['unit'] ?? 'g']) : null;
                $item = $version->items()->create([
                    'day' => $it['day'], 'meal_key' => $it['meal_key'], 'position' => $pos, 'food_id' => $food?->id,
                    'quantity' => filled($it['quantity'] ?? null) ? str_replace(',', '.', $it['quantity']) : null,
                    'unit' => $it['unit'] ?? null, 'quantity_mode' => $it['mode'], 'note' => $it['note'] ?? null,
                ]);
                foreach ($it['alternatives'] ?? [] as $apos => $a) {
                    $fixed = $a['mode'] === 'fixed';
                    $item->alternatives()->create([
                        'position' => $apos,
                        'food_id' => Food::firstOrCreate(['owner_id' => $owner, 'name' => trim($a['food'])], ['default_unit' => $a['unit'] ?? 'g'])->id,
                        'quantity' => $fixed ? str_replace(',', '.', $a['quantity']) : null,
                        'unit' => $fixed ? ($a['unit'] ?? 'g') : null,
                        'quantity_mode' => $a['mode'], 'note' => $a['note'] ?? null,
                    ]);
                }
            }
            $version->allowances()->delete();
            foreach ($data['allowances'] ?? [] as $pos => $q) {
                $version->allowances()->create([
                    'position' => $pos,
                    'food_id' => Food::firstOrCreate(['owner_id' => $owner, 'name' => trim($q['food'])], ['default_unit' => $q['unit']])->id,
                    'quantity' => str_replace(',', '.', $q['quantity']), 'unit' => $q['unit'],
                    'portions' => filled($q['portions'] ?? null) ? str_replace(',', '.', $q['portions']) : null,
                    'portion_label' => filled($q['portion_label'] ?? null) ? trim($q['portion_label']) : null,
                    'meal_keys' => array_values(array_intersect(MealKeys::keys(), $q['meal_keys'])),
                    'note' => $q['note'] ?? null,
                ]);
            }
            Audit::log('menu_version.updated', $version);
        });

        return back()->with('success', 'Bozza salvata.');
    }

    private static function plain($q): ?string
    {
        return $q !== null ? rtrim(rtrim((string) $q, '0'), '.') : null;
    }

    public function publish(MenuVersion $version, PublishMenuVersion $publish)
    {
        Gate::authorize('manage-menu', $version->menu);
        $publish($version);

        return back()->with('success', 'Versione pubblicata.');
    }

    public function newVersion(Request $request, Menu $menu, DuplicateMenuVersion $duplicate)
    {
        Gate::authorize('manage-menu', $menu);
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
        Gate::authorize('manage-menu', $version->menu);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('menus', 'code')->where('owner_id', $request->user()->id)],
            'name' => 'required|string|max:255',
        ]);
        $menu = Menu::create($data + ['owner_id' => $request->user()->id, 'kind' => $version->menu->kind, 'is_initial' => false, 'status' => 'draft', 'description' => $version->menu->description]);
        $copy = $duplicate($version, $menu, $request->user());

        return redirect()->route('menu-versions.edit', $copy)->with('success', 'Schema duplicato.');
    }

    public function archive(Menu $menu)
    {
        Gate::authorize('manage-menu', $menu);
        $menu->update(['status' => 'archived']);
        Audit::log('menu.archived', $menu);

        return back()->with('success', 'Menu archiviato: le prescrizioni consegnate restano invariate.');
    }
}
