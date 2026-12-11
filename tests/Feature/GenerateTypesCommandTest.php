<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use TooInfinity\Lingua\Console\GenerateTypesCommand;

function writePhpCatalog(string $locale = 'en'): void
{
    File::ensureDirectoryExists(lang_path($locale));
    File::put(lang_path($locale).'/messages.php', <<<'PHP'
<?php return [
    'welcome' => 'Welcome!',
    'greeting' => 'Hello, :name!',
    'nested' => ['deep' => 'Deep value'],
    'apples' => ['one' => ':count apple', 'other' => ':count apples'],
];
PHP);
}

describe('command registration', function (): void {
    it('is registered with artisan', function (): void {
        expect(Artisan::all())->toHaveKey('lingua:types');
    });

    it('has correct signature and description', function (): void {
        $command = new GenerateTypesCommand;

        expect($command->getName())->toBe('lingua:types')
            ->and($command->getDescription())->toBe('Generate TypeScript translation definitions from the reference locale');
    });
});

it('generates deterministic definitions from the reference locale PHP catalog', function (): void {
    config([
        'lingua.translation_driver' => 'php',
        'lingua.default' => 'en',
    ]);

    writePhpCatalog('en');
    writePhpCatalog('fr');

    $output = lang_path('lingua-types.ts');

    $this->artisan('lingua:types', ['--output' => $output])->assertSuccessful();

    $contents = File::get($output);

    $this->artisan('lingua:types', ['--output' => $output])->assertSuccessful();

    expect(File::get($output))->toBe($contents)
        ->and($contents)->toContain('export interface TranslationMessages {')
        ->and($contents)->toContain('"messages.welcome": "Welcome!";')
        ->and($contents)->toContain('"messages.greeting": "Hello, :name!";')
        ->and($contents)->toContain('"messages.nested.deep": "Deep value";')
        ->and($contents)->toContain('"messages.apples": {')
        ->and($contents)->toContain('"one": ":count apple";')
        ->and($contents)->toContain('"other": ":count apples";')
        ->and($contents)->toContain('export type TranslationKey = keyof TranslationMessages;');
});

it('uses literal dotted keys and nested traversal for JSON catalogs', function (): void {
    config([
        'lingua.translation_driver' => 'json',
        'lingua.default' => 'en',
    ]);

    File::ensureDirectoryExists(lang_path());
    File::put(lang_path('en.json'), json_encode([
        'auth.login' => 'Flat login',
        'auth' => ['logout' => 'Logout'],
        'nested' => ['deep' => 'Deep'],
    ], JSON_THROW_ON_ERROR));

    $output = lang_path('lingua-types.ts');

    $this->artisan('lingua:types', ['--output' => $output])->assertSuccessful();

    $contents = File::get($output);

    expect($contents)->toContain('"auth.login": "Flat login";')
        ->and($contents)->toContain('"auth.logout": "Logout";')
        ->and($contents)->toContain('"nested.deep": "Deep";');
});

it('uses the configured output path when no option is given', function (): void {
    config([
        'lingua.default' => 'en',
        'lingua.types.output' => lang_path('configured.ts'),
    ]);

    writePhpCatalog();

    $this->artisan('lingua:types')->assertSuccessful();

    expect(File::exists(lang_path('configured.ts')))->toBeTrue();
});

it('matches the canonical generated fixture and its React copy', function (): void {
    config([
        'lingua.translation_driver' => 'php',
        'lingua.default' => 'en',
    ]);

    File::copyDirectory(__DIR__.'/../Fixtures/types/catalog', lang_path());

    $output = lang_path('generated.ts');

    $this->artisan('lingua:types', ['--output' => $output])->assertSuccessful();

    $normalize = static fn (string $contents): string => str_replace("\r\n", "\n", $contents);

    $fixture = $normalize(File::get(__DIR__.'/../Fixtures/types/lingua-types.generated.ts'));
    $reactFixture = $normalize(File::get(__DIR__.'/../../packages/lingua-react/tests/fixtures/lingua-types.generated.ts'));

    expect($normalize(File::get($output)))->toBe($fixture)
        ->and($reactFixture)->toBe($fixture);
});

describe('check mode', function (): void {
    it('fails when the definitions are missing and writes nothing', function (): void {
        config(['lingua.default' => 'en']);

        writePhpCatalog();

        $output = lang_path('lingua-types.ts');

        $this->artisan('lingua:types', ['--output' => $output, '--check' => true])
            ->expectsOutputToContain('missing')
            ->assertFailed();

        expect(File::exists($output))->toBeFalse();
    });

    it('succeeds when the definitions are up to date', function (): void {
        config(['lingua.default' => 'en']);

        writePhpCatalog();

        $output = lang_path('lingua-types.ts');

        $this->artisan('lingua:types', ['--output' => $output])->assertSuccessful();
        $contents = File::get($output);

        $this->artisan('lingua:types', ['--output' => $output, '--check' => true])
            ->expectsOutputToContain('up to date')
            ->assertSuccessful();

        expect(File::get($output))->toBe($contents);
    });

    it('detects stale output without writing files', function (): void {
        config(['lingua.default' => 'en']);

        writePhpCatalog();

        $output = lang_path('lingua-types.ts');
        File::put($output, "stale\n");

        $this->artisan('lingua:types', ['--output' => $output, '--check' => true])
            ->expectsOutputToContain('stale')
            ->assertFailed();

        expect(File::get($output))->toBe("stale\n");
    });
});
