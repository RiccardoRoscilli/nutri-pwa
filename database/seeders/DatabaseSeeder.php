<?php

namespace Database\Seeders;

use App\Domain\FollowUp\RegisterVisit;
use App\Domain\Nutrition\PublishMenuVersion;
use App\Models\DocumentVersion;
use App\Models\Food;
use App\Models\GoalAssignment;
use App\Models\LabTest;
use App\Models\Menu;
use App\Models\MenuVersion;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * SOLO DATI SINTETICI. I menu qui sotto sono esempi tecnici, NON i menu del metodo:
 * i sei moduli reali, le sigle e le varianti vanno acquisiti e validati dalla professionista.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $pro = User::create([
            'name' => 'Dott.ssa Demo',
            'email' => 'pro@example.test',
            'password' => 'password-demo-1',
            'role' => User::ROLE_PROFESSIONAL,
        ]);

        $tests = [
            ['GLU', 'Glicemia basale', 'mg/dL', 'Glucidico'], ['INS', 'Insulina basale', 'µU/mL', 'Glucidico'],
            ['HBA1C', 'HbA1c', 'mmol/mol', 'Glucidico'], ['HOMA', 'HOMA-IR', null, 'Glucidico'],
            ['CHOL', 'Colesterolo totale', 'mg/dL', 'Lipidico'], ['HDL', 'Colesterolo HDL', 'mg/dL', 'Lipidico'],
            ['LDL', 'Colesterolo LDL', 'mg/dL', 'Lipidico'], ['TG', 'Trigliceridi', 'mg/dL', 'Lipidico'],
            ['TSH', 'TSH', 'µUI/mL', 'Tiroide'], ['FT3', 'FT3', 'pg/mL', 'Tiroide'], ['FT4', 'FT4', 'ng/dL', 'Tiroide'],
            ['VITD', '25-OH vitamina D', 'ng/mL', 'Vitamine'], ['B12', 'Vitamina B12', 'pg/mL', 'Vitamine'],
            ['FOL', 'Folati', 'ng/mL', 'Vitamine'], ['HCY', 'Omocisteina', 'µmol/L', 'Altro'],
            ['FERR', 'Ferritina', 'ng/mL', 'Ferro'], ['CREA', 'Creatinina', 'mg/dL', 'Renale'],
            ['EGFR', 'eGFR', 'mL/min/1,73m²', 'Renale'], ['URIC', 'Uricemia', 'mg/dL', 'Altro'],
            ['AST', 'AST', 'U/L', 'Epatico'], ['ALT', 'ALT', 'U/L', 'Epatico'], ['GGT', 'GGT', 'U/L', 'Epatico'],
            ['PCR', 'PCR', 'mg/L', 'Infiammazione'],
        ];
        foreach ($tests as [$code, $name, $unit, $cat]) {
            LabTest::create(['code' => $code, 'name' => $name, 'default_unit' => $unit, 'category' => $cat]);
        }

        DocumentVersion::create(['kind' => 'vademecum', 'version' => '1.0', 'title' => 'Vademecum (segnaposto, testo da acquisire)', 'published_at' => now()]);
        DocumentVersion::create(['kind' => 'privacy', 'version' => '1.0', 'title' => 'Informativa privacy (segnaposto)', 'published_at' => now()]);
        DocumentVersion::firstOrCreate(['kind' => 'consenso', 'version' => '1.0'], ['title' => 'Consenso informato alla consulenza nutrizionale', 'published_at' => now()]);

        // --- Menu di ESEMPIO (struttura tecnica, contenuti fittizi) ---
        $example = [
            'colazione' => [['Yogurt bianco', 125, 'g'], ['Fiocchi d\'avena', 30, 'g']],
            'spuntino' => [['Frutta fresca di stagione', 150, 'g']],
            'pranzo' => [['Pasta integrale', 70, 'g'], ['Verdure di stagione', null, null, 'free', 'A volontà'], ['Olio extravergine d\'oliva', 10, 'g']],
            'merenda' => [['Yogurt bianco', 125, 'g'], ['Mandorle', 15, 'g']],
            'cena' => [['Pesce', 150, 'g'], ['Verdure di stagione', null, null, 'free', 'A volontà'], ['Pane integrale', 40, 'g']],
        ];
        $m1 = $this->menu($pro, 'ES-M1', 'Esempio modulo 1 (comune)', 'module', true, $example);
        $this->menu($pro, 'ES-M2', 'Esempio modulo 2', 'module', false, $example);

        // --- Paziente sintetico con lo scenario d'esempio delle specifiche ---
        $patient = Patient::create([
            'first_name' => 'Mario', 'last_name' => 'Esempio', 'birth_date' => '1980-05-10', 'sex' => 'M',
            'email' => 'mario@example.test', 'owner_id' => $pro->id,
        ]);
        $patient->profile()->create(['height_cm' => 175, 'activity_level' => 'Moderata', 'anamnesis' => 'Dati sintetici di prova.']);

        auth()->login($pro);
        $register = app(RegisterVisit::class);
        $d = fn (int $daysAgo) => now('Europe/Rome')->subDays($daysAgo)->toDateString();
        $register($patient, $pro, ['visited_at' => $d(14), 'weight_kg' => '80.00', 'next' => ['kind' => 'module', 'module_number' => 1, 'menu_version_id' => $m1->id, 'planned_days' => 7], 'idempotency_key' => 'seed-1']);
        $register($patient, $pro, ['visited_at' => $d(7), 'weight_kg' => '79.20', 'events' => [['kind' => 'pl', 'starts_on' => $d(9), 'note' => 'Cena con amici']],
            'next' => ['kind' => 'module', 'module_number' => 2, 'menu_version_id' => MenuVersion::whereHas('menu', fn ($q) => $q->where('code', 'ES-M2'))->value('id'), 'planned_days' => 14], 'idempotency_key' => 'seed-2']);
        auth()->logout();

        GoalAssignment::create(['patient_id' => $patient->id, 'type' => 'hydration', 'target' => 2000, 'unit' => 'ml', 'effective_from' => $d(7), 'author_id' => $pro->id]);
        GoalAssignment::create(['patient_id' => $patient->id, 'type' => 'weigh_days', 'options' => [1, 4], 'effective_from' => $d(7), 'author_id' => $pro->id]);

        $pUser = User::create(['name' => 'Mario Esempio', 'email' => 'paziente@example.test', 'password' => 'password-demo-1', 'role' => User::ROLE_PATIENT]);
        PatientAccount::create(['patient_id' => $patient->id, 'user_id' => $pUser->id, 'status' => 'active']);

        Patient::create(['first_name' => 'Giulia', 'last_name' => 'Prova', 'birth_date' => '1992-11-02', 'sex' => 'F', 'owner_id' => $pro->id]);
    }

    private function menu(User $pro, string $code, string $name, string $kind, bool $initial, array $meals): MenuVersion
    {
        $menu = Menu::create(['owner_id' => $pro->id, 'code' => $code, 'name' => $name, 'kind' => $kind, 'is_initial' => $initial, 'description' => 'Menu di esempio con contenuti fittizi.']);
        $v = MenuVersion::create(['menu_id' => $menu->id, 'version' => 1, 'days' => 7, 'author_id' => $pro->id]);
        for ($day = 1; $day <= 7; $day++) {
            $pos = 0;
            foreach ($meals as $key => $items) {
                foreach ($items as $it) {
                    $food = Food::firstOrCreate(['owner_id' => $pro->id, 'name' => $it[0]], ['default_unit' => $it[2] ?? 'g']);
                    $v->items()->create(['day' => $day, 'meal_key' => $key, 'position' => $pos++, 'food_id' => $food->id,
                        'quantity' => $it[1], 'unit' => $it[2], 'quantity_mode' => $it[3] ?? 'fixed', 'note' => $it[4] ?? null]);
                }
            }
        }

        return app(PublishMenuVersion::class)($v);
    }
}
