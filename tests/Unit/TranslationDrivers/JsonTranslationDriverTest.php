<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use TooInfinity\Lingua\Support\TranslationDrivers\JsonTranslationDriver;

it('loads JSON maps and applies JSON fallback behavior directly', function (): void {
    config([
        'lingua.locales' => ['en', 'fr'],
        'lingua.default' => 'en',
    ]);

    File::ensureDirectoryExists(lang_path());
    File::put(lang_path('en.json'), json_encode([
        'nested' => [
            'translated' => 'Default',
            'fallback' => 'Default fallback',
        ],
        'steps' => ['first', 'second'],
    ]));
    File::put(lang_path('fr.json'), json_encode([
        'nested' => ['translated' => 'Traduit'],
        'steps' => ['premier'],
    ]));

    $driver = new JsonTranslationDriver($this->app);

    expect($driver->translationsForLocale('fr', 'en'))->toBe([
        'nested' => [
            'translated' => 'Traduit',
            'fallback' => 'Default fallback',
        ],
        'steps' => ['premier', 'second'],
    ]);
});
