<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseRefreshTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private runDatabaseRefresh;
    }

    public function refreshDatabase(): void
    {
        // 開発用DBの誤初期化を防止
        $this->assertSame('testing', app()->environment());
        $this->assertSame('mysql', config('database.default'));

        $this->assertSame(
            'bookshelf_testing',
            DB::selectOne('SELECT DATABASE() AS db', [], false)->db
        );

        $this->runDatabaseRefresh();
    }

    public function test_user_can_be_created(): void
    {
        $this->assertDatabaseCount('users', 0);

        $user = User::factory()->create();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => $user->email,
        ]);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_database_is_reset_between_tests(): void
    {
        $this->assertDatabaseCount('users', 0);
    }
}
