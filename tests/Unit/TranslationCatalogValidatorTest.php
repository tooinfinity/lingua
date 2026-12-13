<?php

declare(strict_types=1);

use ReflectionMethod;
use TooInfinity\Lingua\Support\TranslationCatalogValidator;

it('skips non-array group values when flattening a PHP catalog', function (): void {
    $validator = app(TranslationCatalogValidator::class);

    $flattenCatalog = new ReflectionMethod($validator, 'flattenCatalog')->getClosure($validator);

    $result = $flattenCatalog([
        'messages' => ['welcome' => 'Welcome!'],
        'broken' => 'not an array',
    ]);

    expect($result)->toHaveKey('messages.welcome');
    expect(array_key_exists('broken', $result))->toBeFalse();
});
