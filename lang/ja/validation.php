<?php

return [

    'required' => ':attributeを入力してください。',
    'string' => ':attributeは文字列で入力してください。',
    'email' => '正しいメールアドレスを入力してください。',
    'unique' => 'この:attributeは既に登録されています。',
    'confirmed' => ':attributeが一致しません。',

    'min' => [
        'string' => ':attributeは:min文字以上で入力してください。',
    ],

    'max' => [
        'string' => ':attributeは:max文字以内で入力してください。',
    ],

    'custom' => [
        'name' => [
            'required' => '氏名は必須です。',
        ],
    ],

    'attributes' => [
        'name' => 'お名前',
        'email' => 'メールアドレス',
        'password' => 'パスワード',
        'password_confirmation' => '確認用パスワード',
    ],

];
