<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Allegati del paziente in storage privato (mai URL pubblici): per ora le copie firmate
        // di informativa privacy e consenso informato. Il file si apre solo dalla scheda, con autorizzazione.
        Schema::create('attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->string('original_name');
            $t->string('private_path');
            $t->string('mime', 100);
            $t->unsignedInteger('size');
            $t->string('hash', 64);
            $t->foreignId('author_id')->constrained('users');
            $t->timestamps();
        });

        Schema::table('document_acknowledgements', function (Blueprint $t) {
            $t->foreignId('attachment_id')->nullable()->after('mode')->constrained('attachments');
        });

        // Il consenso informato è un documento distinto dall'informativa privacy (specifiche §5 e §9).
        if (! DB::table('document_versions')->where('kind', 'consenso')->exists()) {
            DB::table('document_versions')->insert(['kind' => 'consenso', 'version' => '1.0',
                'title' => 'Consenso informato (segnaposto, testo da acquisire)', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('document_acknowledgements', function (Blueprint $t) {
            $t->dropConstrainedForeignId('attachment_id');
        });
        Schema::dropIfExists('attachments');
        DB::table('document_versions')->where('kind', 'consenso')->where('version', '1.0')->delete();
    }
};
