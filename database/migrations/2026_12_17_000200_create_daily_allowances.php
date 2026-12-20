<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quote giornaliere del menu: alimenti da distribuire nella giornata entro un limite massimo
        // (es. Olio extravergine 10 g = 3 cucchiaini). Valgono per ogni giorno del menu; il paziente
        // dichiara quanto ha usato registrando i pasti indicati in meal_keys.
        Schema::create('menu_daily_allowances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('menu_version_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('position')->default(0);
            $t->foreignId('food_id')->constrained('foods');
            $t->decimal('quantity', 8, 2);            // limite giornaliero nell'unità (es. 10 g)
            $t->string('unit', 20);
            $t->decimal('portions', 6, 2)->nullable(); // stesso limite in misure pratiche (es. 3)
            $t->string('portion_label', 40)->nullable(); // es. cucchiaino
            $t->json('meal_keys');                    // pasti in cui il paziente dichiara quanto ha usato
            $t->text('note')->nullable();
            $t->timestamps();
        });

        // Quanto il paziente dichiara di aver usato in ogni pasto: [{ref, amount}], amount in misure
        // pratiche se la quota le prevede (es. cucchiaini), altrimenti nell'unità della quota.
        Schema::table('meal_logs', function (Blueprint $t) {
            $t->json('allowances')->nullable()->after('choices');
        });
    }

    public function down(): void
    {
        Schema::table('meal_logs', fn (Blueprint $t) => $t->dropColumn('allowances'));
        Schema::dropIfExists('menu_daily_allowances');
    }
};
