<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The sync compares with Google directly and no longer writes a hash. The
    // column stays for now, because the previous release still fills it
    // while this migration runs.
    public function up(): void
    {
        Schema::table('soli_google_contact_syncs', function (Blueprint $table) {
            $table->string('data_hash', 64)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('soli_google_contact_syncs')->whereNull('data_hash')->update(['data_hash' => '']);

        Schema::table('soli_google_contact_syncs', function (Blueprint $table) {
            $table->string('data_hash', 64)->nullable(false)->change();
        });
    }
};
