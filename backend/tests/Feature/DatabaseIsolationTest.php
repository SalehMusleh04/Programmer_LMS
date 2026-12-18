<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseIsolationTest extends TestCase
{
    public function test_database_connection_is_isolated_from_development(): void
    {
        $this->assertSame('testing', app()->environment());

        $connection = DB::connection();

        if ($connection->getDriverName() === 'sqlite') {
            $this->assertSame(':memory:', config('database.connections.sqlite.database'));

            return;
        }

        $this->assertSame('mysql', $connection->getDriverName());
        $this->assertSame('programmer_lms_test', $connection->getDatabaseName());
        $this->assertSame('programmer_lms_test', $connection->getPdo()->query('SELECT DATABASE()')->fetchColumn());
        $this->assertSame('programmer_lms_tester@localhost', $connection->getPdo()->query('SELECT CURRENT_USER()')->fetchColumn());
        $this->assertSame('3307', (string) config('database.connections.mysql.port'));
    }
}
