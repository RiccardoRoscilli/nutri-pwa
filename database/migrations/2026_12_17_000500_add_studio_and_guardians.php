<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dati dello studio della professionista (titolare, indirizzo, finalità): compilati dall'app,
        // usati nei documenti da firmare. Per professionista, pronti per più studi in futuro.
        Schema::table('users', function (Blueprint $t) {
            $t->json('studio')->nullable();
        });
        // Genitori o tutori dei pazienti minorenni (nome, luogo e data di nascita), per l'informativa da firmare.
        Schema::table('patients', function (Blueprint $t) {
            $t->json('guardians')->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('studio'));
        Schema::table('patients', fn (Blueprint $t) => $t->dropColumn('guardians'));
    }
};
