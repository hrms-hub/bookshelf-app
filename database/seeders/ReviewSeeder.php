<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;

class ReviewSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::orderBy('id')->get();
        $books = Book::orderBy('id')->get();

        $comments = [
            ['猫の視点からの描写が面白い。', '人間社会への風刺が印象的でした。', '独特の語り口を楽しめました。'],
            ['人間関係の改善に役立ちました。', '相手の立場を考える大切さを学びました。', '仕事でも実践したい内容です。'],
            ['コードの命名方法が参考になりました。', '実務で活用できる内容です。', '読みやすいコードの重要性を学びました。'],
            ['日々の習慣を見直すきっかけになりました。', '主体的に行動する大切さを学びました。', '繰り返し読みたい一冊です。'],
            ['主人公の正直な性格が印象的です。', 'テンポよく読み進められました。', '登場人物の個性が面白かったです。'],
            ['人類の歴史を幅広く学べました。', '社会の成り立ちについて考えさせられました。', '歴史を見る視点が変わりました。'],
            ['保守性の高いコードを書く参考になります。', '関数の設計について学べました。', '実践的なプログラミングの解説です。'],
            ['アドラー心理学への理解が深まりました。', '対話形式で読みやすかったです。', '人間関係について考えさせられました。'],
            ['芸人の生き方が印象的でした。', '登場人物の心情が丁寧に描かれています。', '夢を追うことについて考えました。'],
            ['データを正しく見る大切さを学びました。', '思い込みを見直すきっかけになりました。', '世界の見方が変わりました。'],
            ['物流の歴史を興味深く学べました。', 'コンテナが経済に与えた影響がよく分かりました。'],
        ];

        foreach ($books as $index => $book) {
            foreach ($comments[$index] as $j => $comment) {
                $user = $users[($index + $j) % $users->count()];

                $exists = Review::where('user_id', $user->id)
                    ->where('book_id', $book->id)
                    ->exists();

                if (! $exists) {
                    Review::create([
                        'user_id' => $user->id,
                        'book_id' => $book->id,
                        'rating' => 3 + (($index + $j) % 3),
                        'comment' => $comment,
                    ]);
                }
            }
        }
    }
}
