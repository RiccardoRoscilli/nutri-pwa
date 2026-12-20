<?php

namespace Tests\Feature;

use App\Models\LabTest;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LabReportReadTest extends TestCase
{
    use RefreshDatabase;

    private User $pro;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-test-flash']);
        $this->pro = User::factory()->create(['role' => 'professional']);
        $this->patient = Patient::create(['first_name' => 'Test', 'last_name' => 'Paziente', 'owner_id' => $this->pro->id]);
        LabTest::create(['code' => 'GLU', 'name' => 'Glicemia basale', 'default_unit' => 'mg/dL', 'category' => 'Glucidico']);
        LabTest::create(['code' => 'HDL', 'name' => 'Colesterolo HDL', 'default_unit' => 'mg/dL', 'category' => 'Lipidico']);
        LabTest::create(['code' => 'TG', 'name' => 'Trigliceridi', 'default_unit' => 'mg/dL', 'category' => 'Lipidico']);
    }

    private function fakeGemini(array $payload, int $status = 200): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => $status === 200
            ? Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($payload)]]]]]])
            : Http::response(['error' => 'x'], $status)]);
    }

    private function upload(?Patient $patient = null)
    {
        return $this->actingAs($this->pro)->post('/patients/'.($patient ?? $this->patient)->public_id.'/lab-reports/read',
            ['file' => UploadedFile::fake()->create('referto.pdf', 50, 'application/pdf')], ['Accept' => 'application/json']);
    }

    public function test_reads_matches_and_flags_values_without_saving(): void
    {
        $this->fakeGemini(['collected_on' => '2026-12-01', 'laboratory' => 'Lab Test', 'results' => [
            ['name' => 'GLUCOSIO', 'code' => 'GLU', 'value' => '92', 'unit' => 'mg/dL', 'reference_range' => '70 - 100'],
            ['name' => 'Colesterolo HDL', 'code' => null, 'value' => '1,4', 'unit' => 'mmol/L', 'reference_range' => '> 1,0'],
            ['name' => 'Sodio', 'code' => null, 'value' => '140', 'unit' => 'mEq/L', 'reference_range' => null],
            ['name' => 'Glicemia', 'code' => 'GLU', 'value' => '95', 'unit' => 'mg/dL', 'reference_range' => null],
        ]]);

        $res = $this->upload()->assertOk()->json();

        $this->assertSame('2026-12-01', $res['collected_on']);
        $this->assertSame('Lab Test', $res['laboratory']);
        $this->assertCount(2, $res['results']);
        $glu = collect($res['results'])->firstWhere('source_name', 'GLUCOSIO');
        $this->assertSame(['92', 'mg/dL', '70 - 100', false], [$glu['value'], $glu['unit'], $glu['reference_range'], $glu['unit_differs']]);
        $hdl = collect($res['results'])->firstWhere('source_name', 'Colesterolo HDL');
        $this->assertTrue($hdl['unit_differs']); // abbinato per nome, unità diversa: da controllare
        // Fuori elenco e doppioni restano a parte.
        $this->assertSame(['Sodio', 'Glicemia'], array_column($res['unmatched'], 'name'));
        // Nulla salvato: né referto né risultati.
        $this->assertSame(0, $this->patient->labReports()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'lab_report.read']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'gemini-test-flash:generateContent') && str_contains(json_encode($r->data()), 'GLU: Glicemia basale'));
    }

    public function test_future_or_invalid_dates_are_dropped(): void
    {
        $this->fakeGemini(['collected_on' => '2099-01-01', 'laboratory' => null, 'results' => []]);
        $this->assertNull($this->upload()->assertOk()->json('collected_on'));
    }

    public function test_service_errors_are_explained(): void
    {
        $this->fakeGemini([], 429);
        $this->upload()->assertStatus(422)->assertJsonPath('message', 'Il servizio di lettura ha raggiunto il limite per oggi. Riprova più tardi o inserisci i valori a mano.');
    }

    public function test_rejects_other_files_other_patients_and_missing_key(): void
    {
        $this->fakeGemini(['results' => []]);
        $this->actingAs($this->pro)->post("/patients/{$this->patient->public_id}/lab-reports/read",
            ['file' => UploadedFile::fake()->create('a.zip', 10, 'application/zip')], ['Accept' => 'application/json'])->assertStatus(422);

        $other = User::factory()->create(['role' => 'professional']);
        $this->upload(Patient::create(['first_name' => 'A', 'last_name' => 'B', 'owner_id' => $other->id]))->assertForbidden();

        config(['services.gemini.key' => null]);
        $this->upload()->assertNotFound();
        $this->actingAs($this->pro)->get("/patients/{$this->patient->public_id}?tab=esami")
            ->assertInertia(fn ($p) => $p->where('labImport', false));
        Http::assertNothingSent();
    }
}
