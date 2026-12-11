<?php

declare(strict_types=1);

use TooInfinity\Lingua\Support\Pluralization\PluralRules;
use TooInfinity\Lingua\Support\Pluralization\PluralTranslator;

/**
 * Shared plural contract cases. The React adapter consumes the same fixture,
 * so both packages must select the same form for each definition and count.
 *
 * @var array{cases: list<array{name: string, locale: string, key: string, count: int|float, translations: array<string, mixed>, replacements?: array<string, string|int|float>, expected: string}>} $pluralContract
 */
$pluralContract = json_decode(
    (string) file_get_contents(__DIR__.'/../../Fixtures/lingua-plural-contract.json'),
    true,
    flags: JSON_THROW_ON_ERROR,
);

$pluralContractDataset = [];

foreach ($pluralContract['cases'] as $case) {
    $pluralContractDataset[$case['name']] = [$case];
}

it('selects the shared plural contract form', function (array $case): void {
    $translator = new PluralTranslator(
        new PluralRules,
        fn (string $locale): array => $case['translations'],
    );

    expect($translator->choice(
        $case['key'],
        $case['count'],
        $case['replacements'] ?? [],
        $case['locale'],
    ))->toBe($case['expected']);
})->with($pluralContractDataset);
