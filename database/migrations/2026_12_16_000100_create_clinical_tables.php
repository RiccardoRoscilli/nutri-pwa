<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->string('first_name');
            $t->string('last_name');
            $t->date('birth_date')->nullable();
            $t->string('sex', 1)->nullable(); // F | M | X
            $t->string('tax_code', 16)->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('address')->nullable();
            $t->string('status', 20)->default('active');
            $t->string('timezone', 64)->default('Europe/Rome');
            $t->foreignId('owner_id')->constrained('users'); // professionista titolare
            $t->timestamps();
            $t->index(['last_name', 'first_name']);
        });

        Schema::create('patient_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->unique()->constrained();
            $t->decimal('height_cm', 5, 1)->nullable();
            $t->string('activity_level', 40)->nullable();
            $t->text('anamnesis')->nullable();
            $t->text('weight_history')->nullable();
            $t->text('notes')->nullable(); // note cliniche interne: mai esposte al paziente
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });

        Schema::create('therapies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->string('name');
            $t->string('dose')->nullable();
            $t->string('frequency')->nullable();
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('lab_tests', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name');
            $t->string('default_unit', 30)->nullable();
            $t->string('category', 40)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('lab_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->date('collected_on');
            $t->string('laboratory')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('author_id')->constrained('users');
            $t->timestamps();
            $t->index(['patient_id', 'collected_on']);
        });

        Schema::create('lab_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lab_report_id')->constrained()->cascadeOnDelete();
            $t->foreignId('lab_test_id')->constrained();
            $t->decimal('value_numeric', 12, 4)->nullable();
            $t->string('value_text')->nullable();
            $t->string('unit', 30)->nullable();
            $t->string('reference_range')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('document_versions', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 40); // vademecum, privacy, consenso
            $t->string('version', 20);
            $t->string('title');
            $t->string('private_path')->nullable();
            $t->string('hash', 64)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['kind', 'version']);
        });

        Schema::create('document_acknowledgements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->foreignId('document_version_id')->constrained();
            $t->date('explained_at');
            $t->string('mode', 40)->default('consegna_spiegazione');
            $t->foreignId('author_id')->constrained('users');
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->string('action', 60);
            $t->string('entity_type', 60)->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->timestamp('occurred_at');
            $t->string('request_id', 64)->nullable();
            $t->json('metadata')->nullable();
            $t->index(['entity_type', 'entity_id']);
            $t->index('occurred_at');
        });
    }
};
