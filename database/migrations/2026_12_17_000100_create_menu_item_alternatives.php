<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Alternative autorizzate di un alimento del menu (es. Pesce 150 g → Pollo 150 g).
        Schema::create('menu_item_alternatives', function (Blueprint $t) {
            $t->id();
            $t->foreignId('menu_item_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('position')->default(0);
            $t->foreignId('food_id')->constrained('foods');
            $t->decimal('quantity', 8, 2)->nullable();
            $t->string('unit', 20)->nullable();
            $t->string('quantity_mode', 20)->default('fixed'); // fixed | free
            $t->text('note')->nullable();
            $t->timestamps();
        });

        // Alternative scelte dal paziente: [{ref, food}] (ref = alimento della prescrizione).
        Schema::table('meal_logs', function (Blueprint $t) {
            $t->json('choices')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('meal_logs', fn (Blueprint $t) => $t->dropColumn('choices'));
        Schema::dropIfExists('menu_item_alternatives');
    }
};
