<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->boolean('unlimited_files')->default(false);
        });

        // Preserve legacy non-basic roles without giving future IDs unlimited storage.
        DB::table('roles')->whereNotIn('id', [
            config('quickadmin.default_role_id'),
            config('quickadmin.can_see_all_records_role_id'),
        ])->where('id', 3)->update(['unlimited_files' => true]);
    }

    public function down(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn('unlimited_files'));
    }
};
