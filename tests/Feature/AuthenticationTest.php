<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private runDatabaseRefresh;
    }

    /**
     * テスト専用データベースの安全確認
     */
    public function refreshDatabase(): void
    {
        $this->assertSame('testing', app()->environment());

        $this->assertSame('mysql', config('database.default'));

        $this->assertSame(
            'bookshelf_testing',
            DB::selectOne('SELECT DATABASE() AS db', [], false)->db
        );

        $this->runDatabaseRefresh();
    }

    /**
     * 正常な入力値で会員登録できること
     */
    public function test_user_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'テストユーザー',
            'email' => 'register-test@example.com',
            'password' => 'BookTest123',
            'password_confirmation' => 'BookTest123',
        ]);

        $response->assertRedirect('/');

        $response->assertSessionHas(
            'success',
            '会員登録が完了しました。'
        );

        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'name' => 'テストユーザー',
            'email' => 'register-test@example.com',
        ]);

        $user = User::where(
            'email',
            'register-test@example.com'
        )->firstOrFail();

        $this->assertTrue(
            Hash::check('BookTest123', $user->password)
        );

        $this->assertAuthenticatedAs($user);
    }

    /**
     * 登録済みのメールアドレスでは会員登録できないこと
     */
    public function test_user_cannot_register_with_duplicate_email(): void
    {
        User::factory()->create([
            'email' => 'duplicate@example.com',
        ]);

        $response = $this->from('/register')->post('/register', [
            'name' => 'テストユーザー',
            'email' => 'duplicate@example.com',
            'password' => 'BookTest123',
            'password_confirmation' => 'BookTest123',
        ]);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors(['email' => 'このメールアドレスは既に登録されています。']);

        $this->assertGuest();

        $this->assertSame(
            1,
            User::where('email', 'duplicate@example.com')->count()
        );
    }

    /**
     * 不正なメールアドレスでは会員登録できないこと
     */
    public function test_user_cannot_register_with_invalid_email(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'テストユーザー',
            'email' => 'invalid-email',
            'password' => 'BookTest123',
            'password_confirmation' => 'BookTest123',
        ]);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors(['email' => '正しいメールアドレスを入力してください。']);

        $this->assertGuest();

        $this->assertDatabaseMissing('users', [
            'email' => 'invalid-email',
        ]);
    }

    /**
     * 短すぎるパスワードでは会員登録できないこと
     */
    public function test_user_cannot_register_with_short_password(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'テストユーザー',
            'email' => 'short-password@example.com',
            'password' => '1234567',
            'password_confirmation' => '1234567',
        ]);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors(['password' => 'パスワードは8文字以上で入力してください。']);

        $this->assertGuest();

        $this->assertDatabaseMissing('users', [
            'email' => 'short-password@example.com',
        ]);
    }

    /**
     * 確認用パスワードが一致しない場合は会員登録できないこと
     */
    public function test_user_cannot_register_with_password_mismatch(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'テストユーザー',
            'email' => 'password-mismatch@example.com',
            'password' => 'BookTest123',
            'password_confirmation' => 'BookTest456',
        ]);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors(['password' => 'パスワードが一致しません。']);

        $this->assertGuest();

        $this->assertDatabaseMissing('users', [
            'email' => 'password-mismatch@example.com',
        ]);
    }

    /**
     * 正常なメールアドレスとパスワードでログインできること
     */
    public function test_user_can_login(): void
    {
        $user = User::factory()->create([
            'email' => 'login-test@example.com',
            'password' => Hash::make('BookTest123'),
        ]);

        $response = $this->withSession([
            'url.intended' => url('/favorites'),
        ])->post('/login', [
            'email' => 'login-test@example.com',
            'password' => 'BookTest123',
        ]);

        $response->assertRedirect('/');

        $response->assertSessionHas(
            'success',
            'ログインしました。'
        );

        $response->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    /**
     * メールアドレスの形式が不正な場合はログインできないこと
     */
    public function test_user_cannot_login_with_invalid_email(): void
    {
        $response = $this->from('/login')->post('/login', [
            'email' => 'invalid-email',
            'password' => 'BookTest123',
        ]);

        $response->assertRedirect('/login');

        $response->assertSessionHasErrors([
            'email' => '正しいメールアドレスを入力してください。',
        ]);

        $this->assertGuest();
    }

    /**
     * パスワードが間違っている場合はログインできないこと
     */
    public function test_user_cannot_login_with_wrong_password(): void
    {
        User::factory()->create([
            'email' => 'login-test@example.com',
            'password' => Hash::make('BookTest123'),
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => 'login-test@example.com',
            'password' => 'WrongPassword123',
        ]);

        $response->assertRedirect('/login');

        $response->assertSessionHasErrors([
            'email' => 'メールアドレスまたはパスワードが正しくありません。',
        ]);

        $this->assertGuest();
    }

    /**
     * 未登録のメールアドレスではログインできないこと
     */
    public function test_user_cannot_login_with_unregistered_email(): void
    {
        $response = $this->from('/login')->post('/login', [
            'email' => 'unregistered@example.com',
            'password' => 'BookTest123',
        ]);

        $response->assertRedirect('/login');

        $response->assertSessionHasErrors([
            'email' => 'メールアドレスまたはパスワードが正しくありません。',
        ]);

        $this->assertGuest();
    }

    /**
     * 必須項目が未入力の場合はログインできないこと
     */
    public function test_user_cannot_login_with_empty_fields(): void
    {
        $response = $this->from('/login')->post('/login', [
            'email' => '',
            'password' => '',
        ]);

        $response->assertRedirect('/login');

        $response->assertSessionHasErrors([
            'email' => 'メールアドレスを入力してください。',
            'password' => 'パスワードを入力してください。',
        ]);

        $this->assertGuest();
    }

    /**
     * ログアウトして認証状態が解除されること
     */
    public function test_user_can_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $this->withSession([
            'logout_test' => 'session-data',
        ]);

        $response = $this->post('/logout');

        $response->assertRedirect('/login');

        $response->assertSessionHas(
            'success',
            'ログアウトしました。'
        );

        $response->assertSessionMissing('logout_test');

        $this->assertGuest();
    }

    /**
     * 会員登録時に入力値が正規化されること
     */
    public function test_registration_normalizes_input(): void
    {
        $response = $this->post('/register', [
            'name' => '  テストユーザー  ',
            'email' => '  NORMALIZE@EXAMPLE.COM  ',
            'password' => 'BookTest123',
            'password_confirmation' => 'BookTest123',
        ]);

        $response->assertRedirect('/');
        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'name' => 'テストユーザー',
            'email' => 'normalize@example.com',
        ]);

        $this->assertAuthenticated();
    }

    /**
     * ログイン時にメールアドレスが正規化されること
     */
    public function test_login_normalizes_email(): void
    {
        $user = User::factory()->create([
            'email' => 'normalize@example.com',
            'password' => Hash::make('BookTest123'),
        ]);

        $response = $this->post('/login', [
            'email' => '  NORMALIZE@EXAMPLE.COM  ',
            'password' => 'BookTest123',
        ]);

        $response->assertRedirect('/');
        $response->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }
}
