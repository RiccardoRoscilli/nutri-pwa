<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('foods', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('default_unit', 20)->default('g');
            $t->timestamps();
        });

        Schema::create('menus', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique(); // sigla della professionista
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('kind', 20)->default('module'); // module | off_program | subsequent
            $t->boolean('is_initial')->default(false); // primo modulo comune
            $t->string('status', 20)->default('draft'); // draft | published | archived
            $t->timestamps();
        });

        Schema::create('menu_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('menu_id')->constrained();
            $t->unsignedInteger('version');
            $t->string('status', 20)->default('draft'); // draft | published | archived
            $t->unsignedTinyInteger('days')->default(7);
            $t->date('valid_from')->nullable();
            $t->date('valid_to')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('author_id')->constrained('users');
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['menu_id', 'version']);
        });

        Schema::create('menu_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('menu_version_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('day');
            $t->string('meal_key', 30);
            $t->unsignedSmallInteger('position')->default(0);
            $t->foreignId('food_id')->nullable()->constrained('foods');
            $t->decimal('quantity', 8, 2)->nullable();
            $t->string('unit', 20)->nullable();
            $t->string('quantity_mode', 20)->default('fixed'); // fixed | free | text
            $t->text('note')->nullable(); // preparazione / indicazioni / alternative autorizzate
            $t->timestamps();
            $t->index(['menu_version_id', 'day', 'meal_key']);
        });

        Schema::create('pathways', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->date('started_on');
            $t->date('ended_on')->nullable();
            $t->string('phase', 30)->default('initial'); // initial | subsequent
            $t->string('status', 20)->default('open');
            $t->timestamps();
        });

        Schema::create('visits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->foreignId('pathway_id')->constrained();
            $t->date('visited_at');
            $t->decimal('weight_kg', 6, 2);
            $t->decimal('height_cm', 5, 1)->nullable();
            $t->decimal('waist_cm', 5, 1)->nullable();
            $t->decimal('hip_cm', 5, 1)->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('author_id')->constrained('users');
            $t->string('idempotency_key', 64)->nullable()->unique();
            $t->timestamps();
            $t->index(['patient_id', 'visited_at']);
        });

        Schema::create('prescriptions', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('patient_id')->constrained();
            $t->foreignId('menu_version_id')->constrained();
            $t->json('snapshot_json'); // copia immutabile della versione + personalizzazioni
            $t->text('instructions')->nullable();
            $t->date('starts_on');
            $t->unsignedSmallInteger('planned_days');
            $t->timestamp('issued_at');
            $t->foreignId('author_id')->constrained('users');
            $t->foreignId('supersedes_id')->nullable()->constrained('prescriptions');
            $t->timestamps();
        });

        Schema::create('periods', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pathway_id')->constrained();
            $t->foreignId('start_visit_id')->constrained('visits');
            $t->foreignId('end_visit_id')->nullable()->constrained('visits');
            $t->foreignId('prescription_id')->nullable()->constrained();
            $t->string('kind', 20); // module | off_program | subsequent
            $t->unsignedTinyInteger('module_number')->nullable();
            $t->string('status', 20)->default('open'); // open | closed
            $t->string('comparison_status', 20)->default('pending'); // pending | included | excluded
            $t->text('comparison_reason')->nullable();
            $t->foreignId('comparison_author_id')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['pathway_id', 'status']);
        });

        Schema::create('period_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('period_id')->constrained();
            $t->string('kind', 20); // pl | gita | altro
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->text('note')->nullable();
            $t->foreignId('author_id')->constrained('users');
            $t->timestamps();
        });
    }
};
