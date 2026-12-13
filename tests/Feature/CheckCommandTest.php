<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use TooInfinity\Lingua\Console\CheckCommand;

function writeCheckPhpCatalog(array $catalog, string $locale = 'en'): void
{
    $langPath = lang_path();

    File::ensureDirectoryExists($langPath.'/'.$locale);

    foreach ($catalog as $group => $values) {
        File::put(
            $langPath.'/'.$locale.'/'.$group.'.php',
            '<?php return '.var_export($values, true).';',
        );
    }
}

function writeCheckJsonCatalog(array $catalog, string $locale = 'en'): void
{
    File::ensureDirectoryExists(lang_path());
    File::put(lang_path($locale.'.json'), json_encode($catalog, JSON_THROW_ON_ERROR));
}

/**
 * Run `lingua:check` directly and return the exit code and captured output.
 *
 * @return array{int, string}
 */
function runCheck(array $options = []): array
{
    $command = app(CheckCommand::class);
    $command->setLaravel(app());

    $input = new ArrayInput($options);
    $output = new BufferedOutput;
    $exitCode = $command->run($input, $output);

    return [$exitCode, $output->fetch()];
}

describe('command registration', function (): void {
    it('is registered with artisan', function (): void {
        expect(Artisan::all())->toHaveKey('lingua:check');
    });

    it('has correct signature and description', function (): void {
        $command = new CheckCommand;

        expect($command->getName())->toBe('lingua:check')
            ->and($command->getDescription())->toBe('Validate translation catalogs across all configured locales');
    });
});

describe('php driver', function (): void {
    beforeEach(function (): void {
        config([
            'lingua.translation_driver' => 'php',
            'lingua.locales' => ['en', 'fr', 'es'],
            'lingua.default' => 'en',
        ]);
    });

    it('detects missing keys, extra keys, type mismatches and placeholder mismatches', function (): void {
        writeCheckPhpCatalog([
            'messages' => [
                'welcome' => 'Welcome!',
                'greeting' => 'Hello, :name!',
                'apples' => ['one' => ':count apple', 'other' => ':count apples'],
                'nested' => ['deep' => 'Deep value'],
            ],
            'values' => [
                'quantity' => 2,
                'enabled' => true,
            ],
        ], 'en');

        writeCheckPhpCatalog([
            'messages' => [
                'greeting' => 'Bonjour, :firstname!',
                'apples' => ['one' => ':count pomme', 'other' => ':count pommes'],
                'nested' => ['deep' => 'Valeur profonde'],
                'bonjour' => 'Bonjour!',
            ],
            'values' => [
                'quantity' => '2',
                'enabled' => true,
            ],
        ], 'fr');

        writeCheckPhpCatalog([
            'messages' => [
                'welcome' => '¡Bienvenido!',
                'greeting' => 'Hola, :name!',
                'apples' => ['one' => ':count manzana', 'other' => ':count manzanas'],
                'nested' => ['deep' => 'Valor profundo'],
            ],
            'values' => [
                'quantity' => 2,
                'enabled' => true,
            ],
        ], 'es');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(1);
        expect($output)->toContain('locale: fr')
            ->and($output)->toContain('[missing]')
            ->and($output)->toContain('messages.welcome')
            ->and($output)->toContain('[extra]')
            ->and($output)->toContain('messages.bonjour')
            ->and($output)->toContain('[type_mismatch]')
            ->and($output)->toContain('values.quantity')
            ->and($output)->toContain('[placeholder_mismatch]')
            ->and($output)->toContain('greeting');
        expect(str_contains($output, 'locale: es'))->toBeFalse();
        expect($output)->toContain('4 error(s) found across 1 locale(s).');
    });

    it('includes the group in placeholder mismatch messages', function (): void {
        writeCheckPhpCatalog([
            'messages' => ['greeting' => 'Hello :name!'],
            'auth' => ['greeting' => 'Welcome!'],
        ], 'en');
        writeCheckPhpCatalog([
            'messages' => ['greeting' => 'Bonjour!'],
            'auth' => ['greeting' => 'Bienvenue!'],
        ], 'fr');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(1);
        expect($output)->toContain('messages.greeting')
            ->and($output)->toContain('auth.greeting')
            ->and($output)->toContain('[placeholder_mismatch]');
    });

    it('validates literal dotted keys in PHP groups', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);

        writeCheckPhpCatalog([
            'messages' => [
                'auth.login' => 'Flat login',
                'auth' => ['login' => 'Nested login'],
                'welcome' => 'Welcome!',
            ],
        ], 'en');
        writeCheckPhpCatalog([
            'messages' => [
                'auth.login' => 'Connexion',
                'welcome' => 'Bienvenue!',
            ],
        ], 'fr');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('No translation catalog errors found');
    });

    it('gives literal dotted PHP keys precedence over nested paths', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);

        writeCheckPhpCatalog([
            'messages' => [
                'auth.login' => 'Flat login',
                'auth' => ['login' => 'Nested login'],
            ],
        ], 'en');
        writeCheckPhpCatalog([
            'messages' => [
                'auth.login' => 'Connexion',
                'auth' => ['login' => 'Anidado'],
            ],
        ], 'fr');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('No translation catalog errors found');
    });

    it('reports a missing literal dotted PHP key', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);

        writeCheckPhpCatalog([
            'messages' => [
                'auth.login' => 'Flat login',
            ],
        ], 'en');
        writeCheckPhpCatalog([
            'messages' => [],
        ], 'fr');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(1);
        expect($output)->toContain('[missing]')
            ->and($output)->toContain('messages.auth.login');
    });

    it('reports placeholder mismatches when a message has multiple placeholders', function (): void {
        writeCheckPhpCatalog([
            'messages' => ['greeting' => 'Hello :name, your order :order is ready.'],
        ], 'en');
        writeCheckPhpCatalog([
            'messages' => ['greeting' => 'Bonjour :firstname, votre commande :order est prête.'],
        ], 'fr');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(1);
        expect($output)->toContain('[placeholder_mismatch]')
            ->and($output)->toContain('greeting');

        // Placeholder names are reported in JSON context; text output names the
        // key and type only.
        [$exitCode, $jsonOutput] = runCheck(['--format' => 'json']);

        $data = json_decode($jsonOutput, true);

        expect($data['errors'][0]['type'])->toBe('placeholder_mismatch')
            ->and($data['errors'][0]['key'])->toBe('greeting')
            ->and($data['errors'][0]['missing_placeholders'])->toEqual(['name'])
            ->and($data['errors'][0]['extra_placeholders'])->toEqual(['firstname']);
    });

    it('succeeds when all catalogs are clean', function (): void {
        writeCheckPhpCatalog([
            'messages' => ['welcome' => 'Welcome!', 'greeting' => 'Hello, :name!'],
        ], 'en');
        writeCheckPhpCatalog([
            'messages' => ['welcome' => 'Bienvenue!', 'greeting' => 'Bonjour, :name!'],
        ], 'fr');
        writeCheckPhpCatalog([
            'messages' => ['welcome' => '¡Bienvenido!', 'greeting' => 'Hola, :name!'],
        ], 'es');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('No translation catalog errors found');
    });

    it('validates only the requested locale when --locale is given', function (): void {
        writeCheckPhpCatalog([
            'messages' => ['welcome' => 'Welcome!', 'greeting' => 'Hello, :name!'],
        ], 'en');
        writeCheckPhpCatalog([
            'messages' => ['greeting' => 'Bonjour, :firstname!', 'bonjour' => 'Bonjour!'],
        ], 'fr');

        [$exitCode, $output] = runCheck(['--locale' => 'fr']);

        expect($exitCode)->toBe(1);
        expect($output)->toContain('greeting')
            ->and($output)->toContain('messages.bonjour')
            ->and($output)->toContain('locale: fr');
    });

    it('respects excluded groups', function (): void {
        config(['lingua.excluded_groups' => ['values']]);

        writeCheckPhpCatalog([
            'messages' => ['welcome' => 'Welcome!'],
            'values' => ['quantity' => 2],
        ], 'en');
        writeCheckPhpCatalog([
            'messages' => ['welcome' => 'Bienvenue!'],
            'values' => ['quantity' => '2'],
        ], 'fr');
        writeCheckPhpCatalog([
            'messages' => ['welcome' => 'Willkommen!'],
            'values' => ['quantity' => 2],
        ], 'es');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('No translation catalog errors found');
    });

    it('fails when the requested locale is not supported', function (): void {
        writeCheckPhpCatalog(['messages' => ['welcome' => 'Welcome!']], 'en');

        [$exitCode, $output] = runCheck(['--locale' => 'de']);

        expect($exitCode)->toBe(1);
        expect($output)->toContain('not supported');
    });

    it('normalizes a hyphenated locale alias before validating', function (): void {
        config([
            'lingua.locales' => ['en', 'fr_FR'],
            'lingua.default' => 'en',
        ]);

        writeCheckPhpCatalog([
            'messages' => ['welcome' => 'Welcome!', 'greeting' => 'Hello!'],
        ], 'en');
        writeCheckPhpCatalog([
            'messages' => ['welcome' => 'Bienvenue!'],
        ], 'fr_FR');

        [$exitCode, $output] = runCheck(['--locale' => 'fr-FR']);

        expect($exitCode)->toBe(1);
        expect($output)->toContain('locale: fr_FR')
            ->and($output)->toContain('[missing]')
            ->and($output)->toContain('messages.greeting');
    });

    it('rejects an unsupported --format value', function (): void {
        writeCheckPhpCatalog(['messages' => ['welcome' => 'Welcome!']], 'en');
        writeCheckPhpCatalog(['messages' => ['welcome' => 'Bienvenue!']], 'fr');

        [$exitCode, $output] = runCheck(['--format' => 'xml']);

        expect($exitCode)->toBe(1);
        expect($output)->toContain('Invalid --format');
    });
});

describe('json driver', function (): void {
    beforeEach(function (): void {
        config([
            'lingua.translation_driver' => 'json',
            'lingua.locales' => ['en', 'fr', 'es'],
            'lingua.default' => 'en',
        ]);
    });

    it('detects missing keys, extra keys, type mismatches and placeholder mismatches', function (): void {
        writeCheckJsonCatalog([
            'welcome' => 'Welcome!',
            'greeting' => 'Hello, :name!',
            'auth.login' => 'Flat login',
            'quantity' => 2,
        ], 'en');

        writeCheckJsonCatalog([
            'greeting' => 'Bonjour, :firstname!',
            'auth.login' => 'Connexion',
            'quantity' => '2',
            'extra.key' => 'Extra',
        ], 'fr');

        writeCheckJsonCatalog([
            'welcome' => '¡Bienvenido!',
            'greeting' => 'Hola, :name!',
        ], 'es');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(1);
        expect($output)->toContain('[missing]')
            ->and($output)->toContain('welcome')
            ->and($output)->toContain('[extra]')
            ->and($output)->toContain('extra.key')
            ->and($output)->toContain('[type_mismatch]')
            ->and($output)->toContain('quantity')
            ->and($output)->toContain('[placeholder_mismatch]')
            ->and($output)->toContain('greeting')
            ->and($output)->toContain('6 error(s) found across 2 locale(s).');
    });

    it('does not split literal dotted JSON keys into nested paths', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);

        writeCheckJsonCatalog(['auth.login' => 'Flat login', 'nested' => ['deep' => 'Deep']], 'en');
        writeCheckJsonCatalog(['auth.login' => 'Connexion', 'nested' => ['deep' => 'Profond']], 'fr');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('No translation catalog errors found');
    });

    it('succeeds when all catalogs are clean', function (): void {
        writeCheckJsonCatalog(['welcome' => 'Welcome!', 'greeting' => 'Hello, :name!'], 'en');
        writeCheckJsonCatalog(['welcome' => 'Bienvenue!', 'greeting' => 'Bonjour, :name!'], 'fr');
        writeCheckJsonCatalog(['welcome' => '¡Bienvenido!', 'greeting' => 'Hola, :name!'], 'es');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('No translation catalog errors found');
    });

    it('attributes a malformed reference catalog to the reference locale once', function (): void {
        config([
            'lingua.translation_driver' => 'json',
            'lingua.locales' => ['en', 'fr', 'es'],
            'lingua.default' => 'en',
        ]);

        File::ensureDirectoryExists(lang_path());
        File::put(lang_path('en.json'), '{not valid json');
        writeCheckJsonCatalog(['welcome' => 'Bienvenue!'], 'fr');
        writeCheckJsonCatalog(['welcome' => '¡Bienvenido!'], 'es');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(1);
        expect($output)->toContain('[file_error]')
            ->and($output)->toContain('locale: en')
            ->and(expect(str_contains($output, 'locale: fr'))->toBeFalse())
            ->and(expect(str_contains($output, 'locale: es'))->toBeFalse());
    });

    it('treats a missing JSON file as an empty catalog', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);

        writeCheckJsonCatalog(['welcome' => 'Welcome!'], 'en');
        // lang/fr.json does not exist

        [$exitCode, $output] = runCheck(['--locale' => 'fr']);

        expect($exitCode)->toBe(1);
        expect($output)->toContain('[missing]')
            ->and($output)->toContain('welcome');
    });

    it('reports malformed JSON as a file error without aborting other locales', function (): void {
        config(['lingua.translation_driver' => 'json', 'lingua.locales' => ['en', 'fr', 'es'], 'lingua.default' => 'en']);

        writeCheckJsonCatalog(['welcome' => 'Welcome!'], 'en');
        File::put(lang_path('fr.json'), '{not valid json');
        writeCheckJsonCatalog(['welcome' => 'Welcome!'], 'es');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(1);
        expect($output)->toContain('[file_error]')
            ->and($output)->toContain('locale: fr');
        expect(str_contains($output, 'locale: es'))->toBeFalse();
    });

    it('rejects a JSON file whose top-level value is not an object', function (): void {
        config(['lingua.translation_driver' => 'json', 'lingua.locales' => ['en', 'fr'], 'lingua.default' => 'en']);

        writeCheckJsonCatalog(['welcome' => 'Welcome!'], 'en');
        File::put(lang_path('fr.json'), '[1, 2, 3]');

        [$exitCode, $output] = runCheck(['--locale' => 'fr']);

        expect($exitCode)->toBe(1);
        expect($output)->toContain('[file_error]');
    });

    it('converts JSON array values and keeps literal dotted keys over nested paths', function (): void {
        config(['lingua.translation_driver' => 'json', 'lingua.locales' => ['en', 'fr'], 'lingua.default' => 'en']);

        writeCheckJsonCatalog([
            'items' => ['first', 'second'],
            'welcome' => 'Welcome!',
            'auth.login' => 'Flat login',
            'auth' => ['login' => 'Nested login'],
        ], 'en');
        writeCheckJsonCatalog([
            'items' => ['uno', 'dos'],
            'welcome' => '¡Bienvenido!',
            'auth.login' => 'Inicio de sesión',
            'auth' => ['login' => 'Anidado'],
        ], 'fr');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('No translation catalog errors found');
    });

    it('reports missing non-string literal dotted JSON keys', function (): void {
        config(['lingua.translation_driver' => 'json', 'lingua.locales' => ['en', 'fr'], 'lingua.default' => 'en']);

        writeCheckJsonCatalog(['settings.timeout' => 30], 'en');
        File::put(lang_path('fr.json'), '{}');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(1);
        expect($output)->toContain('[missing]')
            ->and($output)->toContain('settings.timeout');
    });

    it('reports type mismatches on non-string literal dotted JSON keys', function (): void {
        config(['lingua.translation_driver' => 'json', 'lingua.locales' => ['en', 'fr'], 'lingua.default' => 'en']);

        writeCheckJsonCatalog(['settings.timeout' => 30], 'en');
        writeCheckJsonCatalog(['settings.timeout' => 'thirty'], 'fr');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(1);
        expect($output)->toContain('[type_mismatch]')
            ->and($output)->toContain('settings.timeout');
    });

    it('treats a PHP locale directory that does not exist as empty', function (): void {
        config([
            'lingua.translation_driver' => 'php',
            'lingua.locales' => ['en', 'fr', 'de'],
            'lingua.default' => 'en',
        ]);

        writeCheckPhpCatalog(['messages' => ['welcome' => 'Welcome!']], 'en');

        [$exitCode, $output] = runCheck(['--locale' => 'de']);

        expect($exitCode)->toBe(1);
        expect($output)->toContain('[missing]')
            ->and($output)->toContain('messages.welcome');
    });

    it('skips non-PHP files and non-array PHP groups', function (): void {
        config([
            'lingua.translation_driver' => 'php',
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        writeCheckPhpCatalog(['messages' => ['welcome' => 'Welcome!']], 'en');
        writeCheckPhpCatalog(['messages' => ['welcome' => 'Bienvenue!']], 'fr');
        File::put(lang_path('fr').'/readme.txt', 'not a translation');
        File::put(lang_path('fr').'/notes.php', '<?php return "not an array";');

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('No translation catalog errors found');
    });

    it('compares non-string literal dotted JSON keys by value and type', function (): void {
        config([
            'lingua.translation_driver' => 'json',
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        writeCheckJsonCatalog(['welcome' => 'Welcome!', 'count' => 5, 'obj.nested' => 42], 'en');
        File::put(lang_path('fr.json'), json_encode(['welcome' => 'Bienvenue!', 'count' => 5, 'obj.nested' => 42], JSON_THROW_ON_ERROR));

        [$exitCode, $output] = runCheck();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('No translation catalog errors found');
    });
});

describe('json output', function (): void {
    beforeEach(function (): void {
        config([
            'lingua.translation_driver' => 'php',
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        writeCheckPhpCatalog(['messages' => ['welcome' => 'Welcome!', 'greeting' => 'Hello, :name!']], 'en');
        writeCheckPhpCatalog(['messages' => ['welcome' => 'Bienvenue!', 'greeting' => 'Bonjour, :firstname!']], 'fr');
    });

    it('returns machine-readable json output and a non-zero exit code', function (): void {
        [$exitCode, $output] = runCheck(['--format' => 'json']);

        expect($exitCode)->toBe(1);

        $data = json_decode($output, true);

        expect($data)->toHaveKey('reference')
            ->and($data)->toHaveKey('locales')
            ->and($data)->toHaveKey('passed')
            ->and($data)->toHaveKey('error_count')
            ->and($data)->toHaveKey('errors')
            ->and($data['passed'])->toBeFalse()
            ->and($data['error_count'])->toBe(1)
            ->and($data['errors'][0])->toHaveKey('locale')
            ->and($data['errors'][0])->toHaveKey('group')
            ->and($data['errors'][0])->toHaveKey('key')
            ->and($data['errors'][0])->toHaveKey('type')
            ->and($data['errors'][0])->toHaveKey('message')
            ->and($data['errors'][0]['type'])->toBe('placeholder_mismatch')
            ->and($data['errors'][0]['key'])->toBe('greeting')
            ->and($data['errors'][0]['locale'])->toBe('fr');
    });

    it('reports passed when there are no errors', function (): void {
        writeCheckPhpCatalog(['messages' => ['welcome' => 'Welcome!', 'greeting' => 'Hello, :name!']], 'fr');

        [$exitCode, $output] = runCheck(['--format' => 'json']);

        expect($exitCode)->toBe(0);

        $data = json_decode($output, true);

        expect($data['passed'])->toBeTrue()
            ->and($data['error_count'])->toBe(0)
            ->and($data['errors'])->toEqual([]);
    });
});
