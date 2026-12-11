<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use TooInfinity\Lingua\Exceptions\InvalidPluralDefinitionException;
use TooInfinity\Lingua\Lingua;

beforeEach(function (): void {
    $this->lingua = app(Lingua::class);
    $this->writePhpTranslations = function (string $locale, array $messages): void {
        File::ensureDirectoryExists(lang_path($locale));
        File::put(lang_path($locale).'/messages.php', '<?php return '.var_export($messages, true).';');
    };
    $this->writeJsonTranslations = function (string $locale, array $messages): void {
        File::ensureDirectoryExists(lang_path());
        File::put(lang_path($locale.'.json'), json_encode($messages, JSON_THROW_ON_ERROR));
    };
});

afterEach(function (): void {
    File::deleteDirectory(lang_path());
});

it('selects a plural form with the php driver', function (): void {
    ($this->writePhpTranslations)('en', [
        'apples' => ['one' => ':count apple', 'other' => ':count apples'],
    ]);

    expect($this->lingua->choice('messages.apples', 1))->toBe('1 apple')
        ->and($this->lingua->choice('messages.apples', 0))->toBe('0 apples')
        ->and($this->lingua->choice('messages.apples', 5))->toBe('5 apples');
});

it('follows the active locale plural rules', function (): void {
    config(['lingua.locales' => ['en', 'ru', 'ar']]);
    ($this->writePhpTranslations)('ru', [
        'apples' => [
            'one' => ':count яблоко',
            'few' => ':count яблока',
            'many' => ':count яблок',
            'other' => ':count яблока',
        ],
    ]);
    ($this->writePhpTranslations)('ar', [
        'apples' => [
            'zero' => 'لا تفاح',
            'one' => 'تفاحة واحدة',
            'two' => 'تفاحتان',
            'few' => ':count تفاحات',
            'many' => ':count تفاحة',
            'other' => ':count تفاحة',
        ],
    ]);

    $this->lingua->setLocale('ru');

    expect($this->lingua->choice('messages.apples', 1))->toBe('1 яблоко')
        ->and($this->lingua->choice('messages.apples', 2))->toBe('2 яблока')
        ->and($this->lingua->choice('messages.apples', 5))->toBe('5 яблок')
        ->and($this->lingua->choice('messages.apples', 21))->toBe('21 яблоко')
        ->and($this->lingua->choice('messages.apples', 2, locale: 'ar'))->toBe('تفاحتان')
        ->and($this->lingua->choice('messages.apples', 0, locale: 'ar'))->toBe('لا تفاح');
});

it('normalizes an explicitly supplied locale before loading translations', function (): void {
    config(['lingua.locales' => ['en', 'zh-Hant-TW']]);
    ($this->writePhpTranslations)('zh_Hant_TW', [
        'items' => ['other' => ':count 個'],
    ]);

    expect($this->lingua->choice('messages.items', 2, locale: 'zh-Hant-TW'))->toBe('2 個')
        ->and($this->lingua->choice('messages.items', 2, locale: 'ZH-hant-tw'))->toBe('2 個');
});

it('falls back to the default locale catalog entries across categories', function (): void {
    ($this->writePhpTranslations)('en', [
        'apples' => ['one' => ':count apple', 'other' => ':count apples'],
    ]);
    ($this->writePhpTranslations)('fr', [
        'apples' => ['one' => ':count pomme'],
    ]);

    $this->lingua->setLocale('fr');

    expect($this->lingua->choice('messages.apples', 1))->toBe('1 pomme')
        ->and($this->lingua->choice('messages.apples', 5))->toBe('5 apples');
});

it('uses the other form when the selected category is missing', function (): void {
    ($this->writePhpTranslations)('ru', [
        'apples' => ['one' => ':count яблоко', 'other' => ':count яблока'],
    ]);
    config(['lingua.locales' => ['en', 'ru']]);

    $this->lingua->setLocale('ru');

    expect($this->lingua->choice('messages.apples', 5))->toBe('5 яблока');
});

it('uses the first defined category when other is missing', function (): void {
    ($this->writePhpTranslations)('en', [
        'apples' => ['one' => ':count apple'],
    ]);

    expect($this->lingua->choice('messages.apples', 5))->toBe('5 apple');
});

it('interpolates the count and other replacement values', function (): void {
    ($this->writePhpTranslations)('en', [
        'items' => ['one' => ':count item for :name', 'other' => ':count items for :name'],
    ]);

    expect($this->lingua->choice('messages.items', 3, ['name' => 'Jane']))
        ->toBe('3 items for Jane')
        ->and($this->lingua->choice('messages.items', 1, ['name' => 'Jane']))
        ->toBe('1 item for Jane');
});

it('interpolates Laravel placeholder case variants', function (): void {
    ($this->writePhpTranslations)('en', [
        'items' => ['one' => ':Count item', 'other' => ':Count items / :COUNT'],
    ]);

    expect($this->lingua->choice('messages.items', 3))->toBe('3 items / 3');
});

it('selects a plural form with the json driver', function (): void {
    config(['lingua.translation_driver' => 'json']);
    ($this->writeJsonTranslations)('en', [
        'messages' => [
            'apples' => ['one' => ':count apple', 'other' => ':count apples'],
        ],
        'messages.items' => ['one' => ':count item', 'other' => ':count items'],
    ]);

    expect($this->lingua->choice('messages.apples', 1))->toBe('1 apple')
        ->and($this->lingua->choice('messages.apples', 4))->toBe('4 apples')
        ->and($this->lingua->choice('messages.items', 4))->toBe('4 items');
});

it('returns the key for a missing plural definition', function (): void {
    ($this->writePhpTranslations)('en', ['apples' => ['one' => ':count apple', 'other' => ':count apples']]);

    expect($this->lingua->choice('messages.missing', 1))->toBe('messages.missing')
        ->and($this->lingua->choice('messages.apples.missing', 1))->toBe('messages.apples.missing');
});

it('returns the key when the json driver has no translations', function (): void {
    config(['lingua.translation_driver' => 'json']);

    expect($this->lingua->choice('messages.apples', 1))->toBe('messages.apples');
});

it('throws for a plural definition that is a plain string', function (): void {
    ($this->writePhpTranslations)('en', ['apples' => 'plain string']);

    expect(fn (): string => $this->lingua->choice('messages.apples', 1))
        ->toThrow(InvalidPluralDefinitionException::class, 'Invalid plural definition for translation key "messages.apples" in locale "en"');
});

it('throws for a plural definition that is a list', function (): void {
    ($this->writePhpTranslations)('en', ['apples' => [':count apple', ':count apples']]);

    expect(fn (): string => $this->lingua->choice('messages.apples', 1))
        ->toThrow(InvalidPluralDefinitionException::class, 'Expected a non-empty map of plural categories.');
});

it('throws for a plural definition that is empty', function (): void {
    ($this->writePhpTranslations)('en', ['apples' => []]);

    expect(fn (): string => $this->lingua->choice('messages.apples', 1))
        ->toThrow(InvalidPluralDefinitionException::class, 'Expected a non-empty map of plural categories.');
});

it('throws for a plural definition that exists with a null value', function (): void {
    ($this->writePhpTranslations)('en', ['items' => null]);

    expect(fn (): string => $this->lingua->choice('messages.items', 1))
        ->toThrow(InvalidPluralDefinitionException::class, 'Expected a non-empty map of plural categories.');
});

it('throws for an unknown plural category', function (): void {
    ($this->writePhpTranslations)('en', ['apples' => ['single' => ':count apple']]);

    expect(fn (): string => $this->lingua->choice('messages.apples', 1))
        ->toThrow(InvalidPluralDefinitionException::class, 'Unknown plural category "single".');
});

it('throws for a non-string plural form', function (): void {
    ($this->writePhpTranslations)('en', ['apples' => ['one' => 1]]);

    expect(fn (): string => $this->lingua->choice('messages.apples', 1))
        ->toThrow(InvalidPluralDefinitionException::class, 'The "one" category must be a string.');
});
