<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->unique()->constrained();
            $t->foreignId('user_id')->unique()->constrained();
            $t->string('status', 20)->default('active'); // active | revoked
            $t->timestamps();
        });

        Schema::create('patient_invitations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->foreignId('author_id')->constrained('users');
            $t->timestamps();
        });

        Schema::create('prescribed_meals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prescription_id')->constrained();
            $t->foreignId('patient_id')->constrained();
            $t->date('local_date');
            $t->unsignedTinyInteger('program_day');
            $t->string('meal_key', 30);
            $t->string('scheduled_time', 5)->nullable(); // HH:MM locale
            $t->json('snapshot');
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
            $t->unique(['prescription_id', 'local_date', 'meal_key']);
            $t->index(['patient_id', 'local_date']);
        });

        Schema::create('meal_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prescribed_meal_id')->unique()->constrained();
            $t->string('status', 20); // followed | modified | skipped
            $t->text('note')->nullable();
            $t->timestamp('consumed_at')->nullable();
            $t->timestamp('recorded_at');
            $t->foreignId('actor_id')->constrained('users');
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('voided_at')->nullable();
            $t->timestamps();
        });

        Schema::create('meal_log_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('meal_log_id')->constrained();
            $t->unsignedInteger('version');
            $t->json('data');
            $t->foreignId('actor_id')->constrained('users');
            $t->timestamp('recorded_at');
        });

        Schema::create('meal_deviations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('meal_log_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20); // added | omitted | substituted | quantity | pl | other
            $t->string('item_ref')->nullable();
            $t->string('actual_food')->nullable();
            $t->decimal('quantity', 8, 2)->nullable();
            $t->string('unit', 20)->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
        });

        Schema::create('patient_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->foreignId('period_id')->nullable()->constrained();
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->string('kind', 20); // pl | gita | ricorrenza | altro
            $t->text('note')->nullable();
            $t->string('review_status', 20)->default('pending'); // pending | reviewed
            $t->timestamps();
        });

        Schema::create('hydration_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->unsignedInteger('amount_ml');
            $t->timestamp('consumed_at');
            $t->date('local_date');
            $t->timestamp('recorded_at');
            $t->string('source', 20)->default('manual');
            $t->string('idempotency_key', 64)->nullable()->unique();
            $t->timestamp('voided_at')->nullable();
            $t->timestamps();
            $t->index(['patient_id', 'local_date']);
        });

        Schema::create('goal_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->string('type', 20); // hydration | weigh_days
            $t->unsignedInteger('target')->nullable(); // ml per hydration
            $t->string('unit', 10)->nullable();
            $t->json('options')->nullable(); // weigh_days: [1..7] ISO weekday
            $t->date('effective_from');
            $t->date('effective_to')->nullable();
            $t->foreignId('author_id')->constrained('users');
            $t->timestamps();
        });

        Schema::create('meal_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->string('meal_key', 30);
            $t->string('local_time', 5);
            $t->string('timezone', 64)->default('Europe/Rome');
            $t->date('effective_from');
            $t->timestamps();
        });

        Schema::create('notification_preferences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->string('category', 20); // meals | water | weigh | menu | summary
            $t->boolean('enabled')->default(false); // opt-in esplicito
            $t->string('quiet_start', 5)->nullable();
            $t->string('quiet_end', 5)->nullable();
            $t->unsignedSmallInteger('interval_min')->nullable();
            $t->string('timezone', 64)->default('Europe/Rome');
            $t->timestamps();
            $t->unique(['patient_id', 'category']);
        });

        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('endpoint_hash', 64)->unique();
            $t->text('endpoint'); // cifrato
            $t->text('keys'); // cifrato
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });

        Schema::create('in_app_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('category', 20);
            $t->string('title');
            $t->string('link')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });

        Schema::create('device_connections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->string('provider', 30);
            $t->string('external_user_id')->nullable();
            $t->text('encrypted_tokens')->nullable();
            $t->timestamp('token_expires_at')->nullable();
            $t->string('cursor')->nullable();
            $t->string('status', 20)->default('pending'); // pending | active | expired | error | disconnected
            $t->timestamp('last_success_at')->nullable();
            $t->string('last_error')->nullable();
            $t->timestamps();
        });

        Schema::create('body_measurements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->foreignId('device_connection_id')->nullable()->constrained();
            $t->string('external_key')->nullable();
            $t->timestamp('measured_at');
            $t->date('local_date');
            $t->decimal('weight_kg', 6, 2);
            $t->string('source', 20); // home_manual | home_device
            $t->string('status', 20)->default('valid'); // valid | ambiguous | voided
            $t->timestamps();
            $t->unique(['device_connection_id', 'external_key']);
            $t->index(['patient_id', 'measured_at']);
        });

        Schema::create('device_sync_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('device_connection_id')->constrained();
            $t->timestamp('started_at');
            $t->timestamp('ended_at')->nullable();
            $t->string('status', 20);
            $t->string('error_code')->nullable();
            $t->unsignedInteger('count')->default(0);
        });
    }
};
