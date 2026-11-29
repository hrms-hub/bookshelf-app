<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseConnectionTest extends TestCase
{
    public function test_database_connection_is_testing(): void
    {
        $this->assertSame('testing', app()->environment());

        $this->assertSame('mysql', config('database.default'));

        $this->assertSame(
            'bookshelf_testing',
            config('database.connections.mysql.database')
        );

        $this->assertSame(
            'bookshelf_testing',
            DB::selectOne('SELECT DATABASE() AS db')->db
        );
    }
}
