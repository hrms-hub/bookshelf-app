<?php

namespace Tests\Feature;

use App\Models\User;

class AdvancedSanctumTest extends BasicFeatureTestCase
{
    private function authenticateWithToken(User $user): void
    {
        $token = $user->createToken('bookshelf-test')->plainTextToken;

        $this->withToken($token);
    }

    // A-019: 未認証・無効トークン
    public function test_a019_unauthenticated_requests_are_rejected(): void
    {
        $book = $this->makeBook();
        $data = $this->bookPayload();

        foreach (['POST', 'PUT', 'DELETE'] as $method) {
            $url = $method === 'POST'
                ? '/api/v1/books'
                : '/api/v1/books/'.$book->id;

            $this->json($method, $url, $data)
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => '認証が必要です。',
                ]);
        }

        $this->post('/api/v1/books', $data)
            ->assertUnauthorized()
            ->assertExactJson([
                'message' => '認証が必要です。',
            ]);

        $this->withToken('invalid-token');

        foreach (['POST', 'PUT', 'DELETE'] as $method) {
            $url = $method === 'POST'
                ? '/api/v1/books'
                : '/api/v1/books/'.$book->id;

            $this->json($method, $url, $data)
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => '認証が必要です。',
                ]);
        }

        $this->assertDatabaseCount('books', 1);
        $this->assertModelExists($book);
    }

    // A-019追加: 有効期限切れトークン
    public function test_expired_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $book = $this->makeBook($user);
        $data = $this->bookPayload();

        $token = $user->createToken(
            'expired-token',
            ['*'],
            now()->subMinute()
        )->plainTextToken;

        $this->withToken($token);

        foreach (['POST', 'PUT', 'DELETE'] as $method) {
            $url = $method === 'POST'
                ? '/api/v1/books'
                : '/api/v1/books/'.$book->id;

            $this->json($method, $url, $data)
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => '認証が必要です。',
                ]);
        }

        $this->assertDatabaseCount('books', 1);

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'user_id' => $user->id,
            'title' => $book->title,
            'isbn' => $book->isbn,
        ]);
    }

    // A-020: 認証ユーザーによる書籍登録
    public function test_a020_valid_token_can_create_book(): void
    {
        $user = User::factory()->create();

        $this->authenticateWithToken($user);

        $data = $this->bookPayload();

        $response = $this->postJson('/api/v1/books', $data)
            ->assertCreated();

        $bookId = $response->json('data.id');

        $this->assertDatabaseHas('books', [
            'id' => $bookId,
            'user_id' => $user->id,
            'title' => $data['title'],
            'isbn' => $data['isbn'],
        ]);

        $this->assertDatabaseHas('book_genre', [
            'book_id' => $bookId,
            'genre_id' => $data['genres'][0],
        ]);

        $other = User::factory()->create();

        $invalid = $this->bookPayload();
        $invalid['user_id'] = $other->id;

        $this->postJson('/api/v1/books', $invalid)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);

        $this->assertDatabaseCount('books', 1);
    }

    // A-021: 他人の書籍の更新・削除は禁止
    public function test_a021_other_users_cannot_modify_book(): void
    {
        $book = $this->makeBook();
        $other = User::factory()->create();

        $this->authenticateWithToken($other);

        $data = $this->bookPayload();
        $data['isbn'] = $book->isbn;

        $url = '/api/v1/books/'.$book->id;

        $this->putJson($url, $data)
            ->assertForbidden()
            ->assertExactJson([
                'message' => 'この操作を行う権限がありません。',
            ]);

        $this->deleteJson($url)
            ->assertForbidden()
            ->assertExactJson([
                'message' => 'この操作を行う権限がありません。',
            ]);

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'user_id' => $book->user_id,
            'title' => $book->title,
        ]);
    }

    // A-022: 所有者による書籍更新・削除
    public function test_a022_owner_can_update_and_delete_book(): void
    {
        $owner = User::factory()->create();
        $book = $this->makeBook($owner);
        $review = $this->makeReview($book);

        $this->authenticateWithToken($owner);

        $data = $this->bookPayload();
        $data['isbn'] = $book->isbn;

        $url = '/api/v1/books/'.$book->id;

        $this->putJson($url, $data)
            ->assertOk()
            ->assertJsonPath('data.title', $data['title']);

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'user_id' => $owner->id,
            'title' => $data['title'],
            'isbn' => $data['isbn'],
        ]);

        $this->deleteJson($url)->assertNoContent();

        $this->assertBookRelationsDeleted($book, $review);
    }
}
