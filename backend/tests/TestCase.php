<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Runs before RefreshDatabase can execute any migrations or database writes.
     * SQLite is allowed only in memory; MySQL is allowed only on the named test DB.
     */
    protected function beforeRefreshingDatabase()
    {
        if (! app()->environment('testing')) {
            throw new RuntimeException('Database-writing tests require APP_ENV=testing.');
        }

        $connection = DB::connection();

        if ($connection->getDriverName() === 'sqlite') {
            $database = (string) config('database.connections.sqlite.database');

            if (! in_array($database, [':memory:', 'file::memory:'], true)) {
                throw new RuntimeException('SQLite tests must use an in-memory database.');
            }

            return;
        }

        if ($connection->getDriverName() !== 'mysql'
            || $connection->getDatabaseName() !== 'programmer_lms_test'
            || $connection->getPdo()->query('SELECT DATABASE()')->fetchColumn() !== 'programmer_lms_test'
            || $connection->getPdo()->query('SELECT CURRENT_USER()')->fetchColumn() !== 'programmer_lms_tester@localhost') {
            throw new RuntimeException('MySQL tests require programmer_lms_tester on programmer_lms_test.');
        }
    }
}
