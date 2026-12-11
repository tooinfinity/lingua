<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use TooInfinity\Lingua\Support\Types\TranslationTypeGenerator;

it('emits dotted keys the PHP runtime can resolve', function (): void {
    $generator = new TranslationTypeGenerator;

    expect($generator->generate([
        'messages' => [
            'welcome' => 'Welcome!',
            'greeting' => 'Hello, :name!',
            'nested' => ['deep' => 'Deep value'],
            'apples' => ['other' => ':count apples', 'one' => ':count apple'],
        ],
        'auth' => ['login' => 'Login'],
    ], false))->toBe([
        'auth.login' => 'Login',
        'messages.apples' => ['one' => ':count apple', 'other' => ':count apples'],
        'messages.greeting' => 'Hello, :name!',
        'messages.nested.deep' => 'Deep value',
        'messages.welcome' => 'Welcome!',
    ]);
});

it('skips nested keys containing dots because traversal cannot reach them', function (): void {
    $generator = new TranslationTypeGenerator;

    expect($generator->generate([
        'messages' => [
            'flat.key' => 'Unreachable',
            'welcome' => 'Welcome',
            'list' => ['one', 'two'],
            'count' => 2,
            'enabled' => true,
            'optional' => null,
        ],
    ], false))->toBe([
        'messages.welcome' => 'Welcome',
    ]);
});

it('keeps literal dotted JSON keys and nested traversal with flat keys winning', function (): void {
    $generator = new TranslationTypeGenerator;

    $translations = [
        'auth.login' => 'Flat login',
        'auth' => [
            'login' => 'Nested login',
            'logout' => 'Logout',
        ],
        'nested' => ['deep' => 'Deep value'],
    ];

    expect($generator->generate($translations, true))->toBe([
        'auth.login' => 'Flat login',
        'auth.logout' => 'Logout',
        'nested.deep' => 'Deep value',
    ])->and($generator->generate($translations, false))->toBe([
        'auth.login' => 'Nested login',
        'auth.logout' => 'Logout',
        'nested.deep' => 'Deep value',
    ]);
});

it('rejects maps with unknown plural categories', function (): void {
    $generator = new TranslationTypeGenerator;

    expect($generator->generate([
        'messages' => [
            'apples' => ['one' => ':count apple', 'invalid' => ':count apples'],
        ],
    ], false))->toBe([
        'messages.apples.invalid' => ':count apples',
        'messages.apples.one' => ':count apple',
    ]);
});

it('skips non-string literal keys and keeps partial plural maps traversable', function (): void {
    $generator = new TranslationTypeGenerator;

    expect($generator->generate([
        'count.value' => 2,
        'apples.forms' => ['one' => ':count apple', 'other' => ':count apples'],
        'section' => ['one' => 1, 'other' => 'Other'],
    ], true))->toBe([
        'apples.forms' => ['one' => ':count apple', 'other' => ':count apples'],
        'section.other' => 'Other',
    ]);
});

it('uses the shared payload fixture as a contract input', function (): void {
    $contents = File::get(__DIR__.'/../../Fixtures/lingua-contract.json');
    $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);

    expect($decoded)->toBeArray();

    /** @var array<string, mixed> $translations */
    $translations = $decoded['translations'];

    $generator = new TranslationTypeGenerator;

    expect($generator->generate($translations, true))->toBe([
        'auth.login' => 'تسجيل الدخول',
        'messages.greeting' => 'مرحباً :name',
        'messages.welcome' => 'مرحباً',
        'nested.group.deep' => 'قيمة عميقة',
    ]);
});
