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

    expect($driver->translationsForLocale('fr', ['fr', 'en']))->toBe([
        'nested' => [
            'translated' => 'Traduit',
            'fallback' => 'Default fallback',
        ],
        'steps' => ['premier', 'second'],
    ]);
});

it('treats explicit empty JSON objects as overrides without changing list behavior', function (): void {
    config([
        'lingua.locales' => ['en', 'fr'],
        'lingua.default' => 'en',
    ]);

    File::ensureDirectoryExists(lang_path());
    File::put(lang_path('en.json'), <<<'JSON'
{"section":{"fallback":"Default"},"items":["one","two"],"fallback":"Default value"}
JSON);
    File::put(lang_path('fr.json'), <<<'JSON'
{"section":{},"items":[],"currentOnly":"Locale value"}
JSON);

    $driver = new JsonTranslationDriver($this->app);

    expect($driver->translationsForLocale('fr', ['fr', 'en']))->toBe([
        'section' => [],
        'items' => ['one', 'two'],
        'fallback' => 'Default value',
        'currentOnly' => 'Locale value',
    ]);
});

it('treats an explicitly empty JSON translation map as an override', function (): void {
    config([
        'lingua.locales' => ['en', 'fr'],
        'lingua.default' => 'en',
    ]);

    File::ensureDirectoryExists(lang_path());
    File::put(lang_path('en.json'), '{"fallback":"Default value"}');
    File::put(lang_path('fr.json'), '{}');

    $driver = new JsonTranslationDriver($this->app);

    expect($driver->translationsForLocale('fr', ['fr', 'en']))->toBe([]);
});

it('uses fallback JSON translations when the current-locale file is missing', function (): void {
    config([
        'lingua.locales' => ['en', 'fr'],
        'lingua.default' => 'en',
    ]);

    File::ensureDirectoryExists(lang_path());
    File::put(lang_path('en.json'), '{"fallback":"Default value"}');

    $driver = new JsonTranslationDriver($this->app);

    expect($driver->translationsForLocale('fr', ['fr', 'en']))->toBe([
        'fallback' => 'Default value',
    ]);
});

it('returns current JSON translations when the fallback file is missing', function (): void {
    config([
        'lingua.locales' => ['en', 'fr'],
        'lingua.default' => 'en',
    ]);

    File::ensureDirectoryExists(lang_path());
    File::put(lang_path('fr.json'), '{"current":"Locale value"}');

    $driver = new JsonTranslationDriver($this->app);

    expect($driver->translationsForLocale('fr', ['fr', 'en']))->toBe([
        'current' => 'Locale value',
    ]);
});

it('returns an empty map when both JSON translation files are missing', function (): void {
    config([
        'lingua.locales' => ['en', 'fr'],
        'lingua.default' => 'en',
    ]);

    $driver = new JsonTranslationDriver($this->app);

    expect($driver->translationsForLocale('fr', ['fr', 'en']))->toBe([]);
});
