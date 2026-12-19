<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

class DatabaseIntegrityTest extends DatabaseTestCase
{
    public function test_roles_used_by_a_user_or_payment_cannot_be_deleted_directly(): void
    {
        DB::table('payments')->insert([
            'user_id' => $this->owner->id, 'role_id' => 4, 'payment_amount' => 10,
        ]);
        foreach ([2, 4] as $roleId) {
            try {
                DB::table('roles')->where('id', $roleId)->delete();
                $this->fail('Expected the foreign key to restrict role deletion.');
            } catch (QueryException $error) {
                $this->assertSame(1451, $error->errorInfo[1]);
            }
            $this->assertDatabaseHas('roles', ['id' => $roleId]);
        }
        $this->assertDatabaseHas('users', ['id' => $this->owner->id, 'role_id' => 2]);
        $this->assertDatabaseHas('payments', ['role_id' => 4]);
    }

    public function test_invoice_id_is_unique_across_accounts_but_optional_for_legacy_payments(): void
    {
        $entry = ['role_id' => 3, 'payment_amount' => 10];
        foreach ([$this->owner, $this->other] as $user) {
            DB::table('payments')->insert($entry + ['user_id' => $user->id]);
        }
        $entry['stripe_invoice_id'] = 'in_test_once';
        DB::table('payments')->insert($entry + ['user_id' => $this->owner->id]);
        try {
            DB::table('payments')->insert($entry + ['user_id' => $this->other->id]);
            $this->fail('Expected a duplicate invoice to be rejected.');
        } catch (QueryException $error) {
            $this->assertSame(1062, $error->errorInfo[1]);
        }
        $this->assertDatabaseCount('payments', 3);
    }

    public function test_missing_folder_rolls_back_the_entire_transaction(): void
    {
        $depth = DB::transactionLevel();
        try {
            DB::transaction(function () {
                $folder = DB::table('folders')->insertGetId(['name' => 'Temporary', 'created_by_id' => $this->owner->id]);
                DB::table('files')->insert(['folder_id' => $folder, 'created_by_id' => $this->owner->id]);
                DB::table('files')->insert(['folder_id' => 0, 'created_by_id' => $this->owner->id]);
            });
            $this->fail('Expected a missing folder reference to be rejected.');
        } catch (QueryException $error) {
            $this->assertSame(1452, $error->errorInfo[1]);
        }

        $this->assertSame($depth, DB::transactionLevel());
        $this->assertDatabaseCount('folders', 0);
        $this->assertDatabaseCount('files', 0);
    }
}
