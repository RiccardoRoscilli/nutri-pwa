<?php

namespace Tests\Feature;

use App\Domain\Documents\PrivacyForm;
use App\Models\Attachment;
use App\Models\DocumentVersion;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConsentDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $pro;

    private Patient $patient;

    private DocumentVersion $privacy;

    private DocumentVersion $consent;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->pro = User::factory()->create(['role' => 'professional']);
        $this->patient = Patient::create(['first_name' => 'Test', 'last_name' => 'Paziente', 'owner_id' => $this->pro->id]);
        $this->privacy = DocumentVersion::create(['kind' => 'privacy', 'version' => '1.0', 'title' => 'Informativa privacy', 'published_at' => now()]);
        $this->consent = DocumentVersion::where('kind', 'consenso')->firstOrFail(); // creato dalla migration
    }

    private function sign(DocumentVersion $doc, ?UploadedFile $file, string $mode = 'firma')
    {
        return $this->actingAs($this->pro)->post("/patients/{$this->patient->public_id}/acknowledgements",
            array_filter(['document_version_id' => $doc->id, 'explained_at' => now()->toDateString(), 'mode' => $mode, 'file' => $file]));
    }

    /** Il testo del PDF: la vista che dompdf impagina, con gli stessi dati. */
    private function form(): string
    {
        return view('print.privacy', PrivacyForm::data($this->patient->fresh()))->render();
    }

    private function consents(): array
    {
        $res = $this->actingAs($this->pro)->get("/patients/{$this->patient->public_id}?tab=documenti");

        return collect($res->viewData('page')['props']['documents']['consents'])->keyBy('kind')->all();
    }

    public function test_signed_copy_is_stored_privately_and_status_updates(): void
    {
        $c = $this->consents();
        $this->assertNull($c['privacy']['signed_on']);
        $this->assertNull($c['consenso']['signed_on']);

        // Una semplice consegna non vale come firma.
        $this->sign($this->privacy, null, 'consegna')->assertSessionHasNoErrors();
        $this->assertNull($this->consents()['privacy']['signed_on']);

        $this->sign($this->consent, UploadedFile::fake()->create('consenso firmato.pdf', 120, 'application/pdf'))->assertSessionHasNoErrors();
        $this->sign($this->privacy, null)->assertSessionHasNoErrors();

        $att = Attachment::sole();
        $this->assertSame('consenso firmato.pdf', $att->original_name);
        $this->assertStringStartsWith("patients/{$this->patient->public_id}/documenti/", $att->private_path);
        $this->assertStringNotContainsString('consenso', basename($att->private_path));
        Storage::disk('local')->assertExists($att->private_path);
        $this->assertSame(64, strlen($att->hash));

        $c = $this->consents();
        $this->assertSame(now()->toDateString(), $c['consenso']['signed_on']);
        $this->assertTrue($c['consenso']['has_copy']);
        $this->assertNotNull($c['consenso']['url']);
        $this->assertSame(now()->toDateString(), $c['privacy']['signed_on']);
        $this->assertFalse($c['privacy']['has_copy']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'attachment.uploaded']);
    }

    public function test_download_is_authorized_not_cached_and_logged(): void
    {
        $this->sign($this->consent, UploadedFile::fake()->image('firma.jpg'))->assertSessionHasNoErrors();
        $att = Attachment::sole();

        $res = $this->actingAs($this->pro)->get("/allegati/{$att->id}")->assertOk();
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('inline', $res->headers->get('Content-Disposition'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'attachment.downloaded', 'entity_id' => $att->id]);

        $other = User::factory()->create(['role' => 'professional']);
        $this->actingAs($other)->get("/allegati/{$att->id}")->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'patient']))->get("/allegati/{$att->id}")->assertForbidden();
        auth()->logout();
        $this->get("/allegati/{$att->id}")->assertRedirect('/login');
    }

    public function test_rejects_files_that_are_not_pdf_or_images(): void
    {
        $this->sign($this->consent, UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'))->assertSessionHasErrors('file');
        $this->sign($this->consent, UploadedFile::fake()->create('grande.pdf', 20000, 'application/pdf'))->assertSessionHasErrors('file');
        $this->assertSame(0, Attachment::count());
        $this->assertSame(0, $this->patient->hasMany(\App\Models\DocumentAcknowledgement::class)->count());
    }

    public function test_privacy_form_is_prefilled_for_adults_and_minors(): void
    {
        config(['studio.titolare' => 'la Dott.ssa Anna Verdi', 'studio.citta' => 'Roma', 'studio.via' => 'Appia', 'studio.civico' => '12', 'studio.tessera_sanitaria' => false]);
        $this->patient->update(['first_name' => 'Giulia', 'last_name' => 'Bianchi', 'sex' => 'F', 'birth_place' => 'Napoli', 'birth_date' => '1980-05-04', 'tax_code' => 'bncglu80e44f839x']);

        // Il PDF si scarica, generato sul server.
        $res = $this->actingAs($this->pro)->get("/patients/{$this->patient->public_id}/documenti/informativa-privacy.pdf")->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename="Informativa privacy - Bianchi Giulia.pdf"', $res->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.exported']);

        $html = $this->form();
        foreach (['La sottoscritta', 'Giulia Bianchi', 'nata a <span class="fill">Napoli</span> il <span class="fill">04/05/1980</span>', 'BNCGLU80E44F839X', 'la Dott.ssa Anna Verdi', 'Appia'] as $t) {
            $this->assertStringContainsString($t, $html);
        }
        $this->assertStringNotContainsString('Sistema Tessera Sanitaria', $html);
        $this->assertStringNotContainsString('esercenti la responsabilità genitoriale', $html);
        $this->assertSame([], PrivacyForm::missing($this->patient->fresh()));

        // Minore: firmano i genitori, i dati del minore sono precompilati.
        $this->patient->update(['birth_date' => now()->subYears(12)->toDateString(), 'birth_place' => null]);
        $this->assertStringContainsString('esercenti la responsabilità genitoriale della minore', $this->form());
        $missing = PrivacyForm::missing($this->patient->fresh());
        $this->assertContains('luogo di nascita del paziente (scheda Profilo)', $missing);
        $this->assertContains('genitori o tutori del minore (scheda Profilo)', $missing);

        $other = User::factory()->create(['role' => 'professional']);
        $this->actingAs($other)->get("/patients/{$this->patient->public_id}/documenti/informativa-privacy.pdf")->assertForbidden();
    }

    public function test_birth_place_is_saved_with_the_profile(): void
    {
        $this->actingAs($this->pro)->post('/patients', ['first_name' => 'Luca', 'last_name' => 'Neri', 'birth_place' => 'Torino'])->assertSessionHasNoErrors();
        $this->assertSame('Torino', Patient::where('last_name', 'Neri')->value('birth_place'));
    }

    public function test_studio_data_entered_in_the_app_fill_the_form(): void
    {
        $this->actingAs($this->pro)->get('/studio')->assertOk();
        $this->actingAs($this->pro)->patch('/studio', ['titolare' => '', 'citta' => '', 'via' => '', 'finalita' => ''])
            ->assertSessionHasErrors(['titolare', 'citta', 'via', 'finalita']);
        $this->actingAs($this->pro)->patch('/studio', ['titolare' => ' la Dott.ssa Sara Blu ', 'citta' => 'Milano', 'via' => 'Dante',
            'civico' => '7', 'finalita' => 'consulenza nutrizionale', 'tessera_sanitaria' => false])->assertSessionHasNoErrors();
        $this->assertSame('la Dott.ssa Sara Blu', $this->pro->fresh()->studio['titolare']);

        $html = $this->form();
        foreach (['la Dott.ssa Sara Blu', 'Milano', 'Dante', 'consulenza nutrizionale'] as $t) {
            $this->assertStringContainsString($t, $html);
        }
        $this->assertStringNotContainsString('Sistema Tessera Sanitaria', $html);
    }

    public function test_guardians_are_kept_only_for_minors_and_printed(): void
    {
        $base = ['first_name' => 'Leo', 'last_name' => 'Gialli', 'sex' => 'M', 'birth_place' => 'Bari'];
        $guardians = [['name' => 'Paola Gialli', 'birth_place' => 'Lecce', 'birth_date' => '1985-03-02'], ['name' => '', 'birth_place' => '', 'birth_date' => '']];

        $this->actingAs($this->pro)->patch("/patients/{$this->patient->public_id}", $base + ['birth_date' => now()->subYears(10)->toDateString(), 'guardians' => $guardians])
            ->assertSessionHasNoErrors();
        $this->assertSame([['name' => 'Paola Gialli', 'birth_place' => 'Lecce', 'birth_date' => '1985-03-02']], $this->patient->fresh()->guardians);

        $html = $this->form();
        foreach (['Paola Gialli', 'Lecce', '02/03/1985', 'responsabilità genitoriale del minore'] as $t) {
            $this->assertStringContainsString($t, $html);
        }
        $this->assertNotContains('genitori o tutori del minore (scheda Profilo)', PrivacyForm::missing($this->patient->fresh()));

        // Diventato maggiorenne (o data corretta): i genitori non servono più.
        $this->actingAs($this->pro)->patch("/patients/{$this->patient->public_id}", $base + ['birth_date' => '1990-01-01', 'guardians' => $guardians])
            ->assertSessionHasNoErrors();
        $this->assertNull($this->patient->fresh()->guardians);
    }

    public function test_consent_form_is_a_draft_until_approved(): void
    {
        $this->patient->update(['first_name' => 'Giulia', 'last_name' => 'Bianchi', 'sex' => 'F', 'birth_place' => 'Napoli', 'birth_date' => '1980-05-04']);
        $render = fn () => view('print.consenso', \App\Domain\Documents\ConsentForm::data($this->patient->fresh()))->render();

        $res = $this->actingAs($this->pro)->get("/patients/{$this->patient->public_id}/documenti/consenso-informato.pdf")->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('Consenso informato - Bianchi Giulia.pdf', $res->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $res->getContent());

        $html = $render();
        $this->assertStringContainsString('BOZZA DA VALIDARE', $html);
        $this->assertStringContainsString('La sottoscritta', $html);
        $this->assertStringContainsString('nata a <span class="fill">Napoli</span>', $html);
        $this->assertStringContainsString('Legge 22 dicembre 2017, n. 219', $html);
        $this->assertContains("iscrizione all'Albo (Altro → Dati dello studio)", \App\Domain\Documents\ConsentForm::missing($this->patient->fresh()));

        $this->actingAs($this->pro)->patch('/studio', ['titolare' => 'la Dott.ssa Sara Blu', 'albo' => 'Ordine dei Biologi, sez. A n. AA_1', 'citta' => 'Milano',
            'via' => 'Dante', 'civico' => '7', 'finalita' => 'consulenza nutrizionale', 'tessera_sanitaria' => true, 'consenso_approvato' => true])->assertSessionHasNoErrors();
        $html = $render();
        $this->assertStringNotContainsString('BOZZA DA VALIDARE', $html);
        $this->assertStringContainsString('Professionista: <span class="fill">Dott.ssa Sara Blu</span>', $html);
        $this->assertStringContainsString('Ordine dei Biologi, sez. A n. AA_1', $html);
        $this->assertStringContainsString('Milano, via Dante n. 7', $html);
        $this->assertSame([], \App\Domain\Documents\ConsentForm::missing($this->patient->fresh()));

        $other = User::factory()->create(['role' => 'professional']);
        $this->actingAs($other)->get("/patients/{$this->patient->public_id}/documenti/consenso-informato.pdf")->assertForbidden();
    }
}
