<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use TooInfinity\Lingua\Support\TranslationDrivers\PhpTranslationDriver;

it('loads PHP groups and applies the PHP fallback merge rules directly', function (): void {
    config([
        'lingua.locales' => ['en', 'fr'],
        'lingua.default' => 'en',
    ]);

    File::ensureDirectoryExists(lang_path('en'));
    File::ensureDirectoryExists(lang_path('fr'));
    File::put(lang_path('en').'/common.php', <<<'PHP'
<?php return [
    'nested' => ['translated' => 'Default', 'fallback' => 'Default fallback'],
    'steps' => ['first', 'second'],
];
PHP);
    File::put(lang_path('fr').'/common.php', <<<'PHP'
<?php return [
    'nested' => ['translated' => 'Traduit'],
    'steps' => ['premier'],
];
PHP);

    $driver = new PhpTranslationDriver($this->app);

    expect($driver->translationsForLocale('fr', 'en'))->toBe([
        'common' => [
            'nested' => [
                'translated' => 'Traduit',
                'fallback' => 'Default fallback',
            ],
            'steps' => ['premier'],
        ],
    ]);
});

it('uses the fallback group when the current-locale group is missing', function (): void {
    config([
        'lingua.locales' => ['en', 'fr'],
        'lingua.default' => 'en',
    ]);

    File::ensureDirectoryExists(lang_path('en'));
    File::put(lang_path('en').'/fallback.php', "<?php return ['key' => 'Default'];");

    $driver = new PhpTranslationDriver($this->app);

    expect($driver->translationGroup('fallback', 'fr', 'en'))->toBe([
        'key' => 'Default',
    ]);
});

it('treats explicit empty PHP maps as overrides while preserving list behavior', function (): void {
    config([
        'lingua.locales' => ['en', 'fr'],
        'lingua.default' => 'en',
    ]);

    File::ensureDirectoryExists(lang_path('en'));
    File::ensureDirectoryExists(lang_path('fr'));
    File::put(lang_path('en').'/empty.php', "<?php return ['fallback' => 'Default'];");
    File::put(lang_path('fr').'/empty.php', '<?php return [];');
    File::put(lang_path('en').'/common.php', <<<'PHP'
<?php return [
    'section' => ['fallback' => 'Default'],
    'items' => ['one', 'two'],
];
PHP);
    File::put(lang_path('fr').'/common.php', <<<'PHP'
<?php return [
    'section' => [],
    'items' => [],
];
PHP);

    $driver = new PhpTranslationDriver($this->app);

    expect($driver->translationsForLocale('fr', 'en'))->toBe([
        'common' => [
            'section' => [],
            'items' => [],
        ],
        'empty' => [],
    ])
        ->and($driver->translationGroup('empty', 'fr', 'en'))->toBe([])
        ->and($driver->translationGroup('common', 'fr', 'en'))->toBe([
            'section' => [],
            'items' => [],
        ])
        ->and($driver->translationsForGroups(['empty'], 'fr', 'en'))->toBe([
            'empty' => [],
        ]);
});
