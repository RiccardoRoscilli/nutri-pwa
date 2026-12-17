<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Luogo di nascita: serve per precompilare l'informativa privacy da firmare ("nato a ... il ...").
        Schema::table('patients', function (Blueprint $t) {
            $t->string('birth_place', 100)->nullable()->after('birth_date');
        });
        DB::table('document_versions')->where('kind', 'privacy')->where('version', '1.0')
            ->update(['title' => 'Informativa privacy (art. 13 GDPR)', 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $t) {
            $t->dropColumn('birth_place');
        });
    }
};
