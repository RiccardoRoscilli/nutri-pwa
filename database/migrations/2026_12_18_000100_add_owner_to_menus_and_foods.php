<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ogni professionista ha il proprio catalogo menu e il proprio elenco alimenti.
 * I dati già presenti passano al primo professionista registrato.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menus', function (Blueprint $t) {
            $t->foreignId('owner_id')->nullable()->after('id')->constrained('users');
        });
        Schema::table('foods', function (Blueprint $t) {
            $t->foreignId('owner_id')->nullable()->after('id')->constrained('users');
        });

        $first = DB::table('users')->where('role', 'professional')->orderBy('id')->value('id');
        if ($first) {
            DB::table('menus')->whereNull('owner_id')->update(['owner_id' => $first]);
            DB::table('foods')->whereNull('owner_id')->update(['owner_id' => $first]);
        }

        Schema::table('menus', function (Blueprint $t) {
            $t->dropUnique('menus_code_unique');
            $t->unique(['owner_id', 'code']);
        });
        Schema::table('foods', function (Blueprint $t) {
            $t->dropUnique('foods_name_unique');
            $t->unique(['owner_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('menus', function (Blueprint $t) {
            $t->dropUnique(['owner_id', 'code']);
            $t->dropConstrainedForeignId('owner_id');
            $t->unique('code');
        });
        Schema::table('foods', function (Blueprint $t) {
            $t->dropUnique(['owner_id', 'name']);
            $t->dropConstrainedForeignId('owner_id');
            $t->unique('name');
        });
    }
};
