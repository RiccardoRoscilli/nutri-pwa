<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Il consenso informato ha ora un testo (bozza da validare, vedi DECISIONI.md punto 23).
        DB::table('document_versions')->where('kind', 'consenso')->where('version', '1.0')
            ->update(['title' => 'Consenso informato alla consulenza nutrizionale', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('document_versions')->where('kind', 'consenso')->where('version', '1.0')
            ->update(['title' => 'Consenso informato (segnaposto, testo da acquisire)', 'updated_at' => now()]);
    }
};
