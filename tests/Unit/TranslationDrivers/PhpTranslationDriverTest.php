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
