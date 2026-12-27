<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Keystone's migrations are dated 2024_01_01. On a fresh database, an app
 * whose users table migration is dated later reaches Keystone's first
 * migration before the table exists.
 */
class UsersTableMigrationTest extends TestCase
{
    #[Test]
    public function a_missing_users_table_fails_with_a_message_naming_the_table()
    {
        Schema::drop('users');

        $migration = require base_path('database/migrations/2024_01_01_00001_add_keystone_fields_to_users_table.php');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("need the 'users' table to exist first");

        $migration->up();
    }

    #[Test]
    public function an_existing_users_table_gets_the_tenant_column_only_once()
    {
        $migration = require base_path('database/migrations/2024_01_01_00001_add_keystone_fields_to_users_table.php');

        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasColumn('users', 'tenant_id'));
    }
}
