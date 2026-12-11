<?php

declare(strict_types=1);

use TooInfinity\Lingua\Support\Pluralization\PluralCategory;
use TooInfinity\Lingua\Support\Pluralization\PluralRules;

it('selects the CLDR category for the locale and count', function (string $locale, int|float $count, PluralCategory $expected): void {
    expect((new PluralRules)->select($locale, $count))->toBe($expected);
})->with([
    'english one' => ['en', 1, PluralCategory::One],
    'english zero' => ['en', 0, PluralCategory::Other],
    'english fractional' => ['en', 1.5, PluralCategory::Other],
    'english region' => ['en_US', 1, PluralCategory::One],
    'french zero' => ['fr', 0, PluralCategory::One],
    'french fractional' => ['fr', 1.5, PluralCategory::One],
    'french plural' => ['fr', 2, PluralCategory::Other],
    'russian one' => ['ru', 1, PluralCategory::One],
    'russian few' => ['ru', 2, PluralCategory::Few],
    'russian many' => ['ru', 5, PluralCategory::Many],
    'russian boundary' => ['ru', 21, PluralCategory::One],
    'russian teen boundary' => ['ru', 11, PluralCategory::Many],
    'russian fractional' => ['ru', 1.5, PluralCategory::Other],
    'polish few' => ['pl', 22, PluralCategory::Few],
    'polish many' => ['pl', 25, PluralCategory::Many],
    'arabic zero' => ['ar', 0, PluralCategory::Zero],
    'arabic one' => ['ar', 1, PluralCategory::One],
    'arabic two' => ['ar', 2, PluralCategory::Two],
    'arabic few' => ['ar', 3, PluralCategory::Few],
    'arabic many' => ['ar', 11, PluralCategory::Many],
    'arabic other' => ['ar', 100, PluralCategory::Other],
    'japanese other' => ['ja', 1, PluralCategory::Other],
    'chinese script locale' => ['zh_Hant_TW', 2, PluralCategory::Other],
]);

it('reuses a cached ICU formatter for a locale', function (): void {
    $rules = new PluralRules(true);

    expect($rules->select('en', 1))->toBe(PluralCategory::One)
        ->and($rules->select('en', 2))->toBe(PluralCategory::Other);
});

it('falls back to the English rule for an unknown locale', function (): void {
    expect(new PluralRules(true)->select('not a locale!', 1))->toBe(PluralCategory::One);
});

it('uses the English one/other rule when ICU is unavailable', function (): void {
    $rules = new PluralRules(false);

    expect($rules->select('en', 1))->toBe(PluralCategory::One)
        ->and($rules->select('en', 1.0))->toBe(PluralCategory::One)
        ->and($rules->select('en', 0))->toBe(PluralCategory::Other)
        ->and($rules->select('en', 1.5))->toBe(PluralCategory::Other)
        ->and($rules->select('ru', 5))->toBe(PluralCategory::Other);
});
