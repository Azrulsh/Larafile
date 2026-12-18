<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->changeDeleteRule('RESTRICT');
    }

    public function down(): void
    {
        $this->changeDeleteRule('CASCADE');
    }

    private function changeDeleteRule(string $rule): void
    {
        // The original migrations used two different names for users.role_id.
        $changes = [];
        foreach (['users', 'payments'] as $table) {
            $keys = DB::select(
                "SELECT CONSTRAINT_NAME AS fk FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'role_id'
                 AND REFERENCED_TABLE_NAME = 'roles' AND REFERENCED_COLUMN_NAME = 'id'",
                [$table]
            );
            if (count($keys) !== 1 || !preg_match('/^[a-zA-Z0-9_]+$/', $keys[0]->fk)) {
                throw new RuntimeException("Review the role foreign key on {$table} before migrating.");
            }
            $name = $keys[0]->fk;
            $next = $rule === 'RESTRICT' ? "{$table}_role_restrict" : "{$table}_role_cascade";
            if ($name !== $next) {
                $changes[] = "ALTER TABLE `{$table}` DROP FOREIGN KEY `{$name}`,
                    ADD CONSTRAINT `{$next}` FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE {$rule}";
            }
        }
        foreach ($changes as $sql) {
            DB::statement($sql);
        }
    }
};
