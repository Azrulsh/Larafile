<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->index(['created_by_id', 'deleted_at']);
            $table->index(['folder_id', 'deleted_at', 'created_by_id']);
            $table->index('uuid');
        });

        // Remove only the fallback indexes created by a previous rollback.
        foreach (['files_owner_fk_fallback', 'files_folder_fk_fallback'] as $index) {
            if (Schema::hasIndex('files', $index)) {
                Schema::table('files', fn (Blueprint $table) => $table->dropIndex($index));
            }
        }
    }

    public function down(): void
    {
        // InnoDB may remove implicit foreign key indexes when a composite index covers them.
        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('files', function (Blueprint $table) {
                if (!Schema::hasIndex('files', ['created_by_id'])) {
                    $table->index('created_by_id', 'files_owner_fk_fallback');
                }
                if (!Schema::hasIndex('files', ['folder_id'])) {
                    $table->index('folder_id', 'files_folder_fk_fallback');
                }
            });
        }

        Schema::table('files', function (Blueprint $table) {
            $table->dropIndex(['created_by_id', 'deleted_at']);
            $table->dropIndex(['folder_id', 'deleted_at', 'created_by_id']);
            $table->dropIndex(['uuid']);
        });
    }
};
