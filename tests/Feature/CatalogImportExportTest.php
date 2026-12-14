<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use TooInfinity\Lingua\Console\ExportCommand;
use TooInfinity\Lingua\Console\ImportCommand;

function writeIePhpCatalog(array $catalog, string $locale = 'en'): void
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

function writeIeJsonCatalog(array $catalog, string $locale = 'en'): void
{
    File::ensureDirectoryExists(lang_path());
    File::put(lang_path($locale.'.json'), json_encode($catalog, JSON_THROW_ON_ERROR));
}

function runIeExport(array $options = []): array
{
    $command = app(ExportCommand::class);
    $command->setLaravel(app());

    $input = new ArrayInput($options);
    $output = new BufferedOutput;
    $exitCode = $command->run($input, $output);

    return [$exitCode, $output->fetch()];
}

function runIeImport(string $input, array $options = []): array
{
    $command = app(ImportCommand::class);
    $command->setLaravel(app());

    $inputDef = array_merge(['input' => $input], $options);
    $input = new ArrayInput($inputDef);
    $output = new BufferedOutput;
    $exitCode = $command->run($input, $output);

    return [$exitCode, $output->fetch()];
}

function writeIeCsvFile(string $content, string $name = 'catalog.csv'): string
{
    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$name;
    File::put($path, $content);

    return $path;
}

describe('command registration', function (): void {
    it('registers lingua:export with artisan', function (): void {
        expect(Artisan::all())->toHaveKey('lingua:export');
    });

    it('registers lingua:import with artisan', function (): void {
        expect(Artisan::all())->toHaveKey('lingua:import');
    });

    it('has correct signatures and descriptions', function (): void {
        expect((new ExportCommand)->getName())->toBe('lingua:export')
            ->and((new ExportCommand)->getDescription())
            ->toBe('Export translation catalogs to a CSV interchange format');
        expect((new ImportCommand)->getName())->toBe('lingua:import')
            ->and((new ImportCommand)->getDescription())
            ->toBe('Import translation catalogs from a CSV interchange format');
    });
});

describe('php driver export', function (): void {
    beforeEach(function (): void {
        config([
            'lingua.translation_driver' => 'php',
            'lingua.locales' => ['en', 'fr', 'es'],
            'lingua.default' => 'en',
        ]);

        writeIePhpCatalog([
            'messages' => [
                'welcome' => 'Welcome!',
                'greeting' => 'Hello, :name!',
                'nested' => ['deep' => 'Deep value'],
            ],
            'values' => [
                'quantity' => 2,
                'enabled' => true,
            ],
        ], 'en');

        writeIePhpCatalog([
            'messages' => ['welcome' => 'Bienvenue!', 'greeting' => 'Bonjour, :name!'],
        ], 'fr');
    });

    it('exports every locale as CSV rows with locale, group, key, value', function (): void {
        [$exitCode, $output] = runIeExport();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('locale,group,key,value');
        expect($output)->toContain('en,messages,welcome,Welcome!');
        expect($output)->toContain('en,messages,nested.deep,Deep value');
        expect($output)->toContain('en,values,quantity,2');
        expect($output)->toContain('en,values,enabled,true');
        expect($output)->toContain('fr,messages,welcome,Bienvenue!');
        expect(str_contains($output, "\nes,"))->toBeFalse();
    });

    it('escapes values containing commas, quotes and newlines', function (): void {
        writeIePhpCatalog(['messages' => ['quote' => 'He said "hi", then left']], 'en');

        [$exitCode, $output] = runIeExport();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('en,messages,quote,"He said ""hi"", then left"');
    });

    it('represents null leaf values as empty fields', function (): void {
        writeIePhpCatalog(['messages' => ['empty' => null]], 'en');

        [$exitCode, $output] = runIeExport();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('en,messages,empty,');
    });

    it('exports nothing for an unsupported locale', function (): void {
        [$exitCode, $output] = runIeExport(['--locale' => 'de']);

        expect($exitCode)->toBe(0);
        expect($output)->toBe("locale,group,key,value\n");
    });

    it('exports only the requested locale when --locale is given', function (): void {
        [$exitCode, $output] = runIeExport(['--locale' => 'fr']);

        expect($exitCode)->toBe(0);
        expect($output)->toContain('fr,messages,welcome,Bienvenue!');
        expect(str_contains($output, 'en,'))->toBeFalse();
    });

    it('exports only selected groups when --groups is given', function (): void {
        [$exitCode, $output] = runIeExport(['--groups' => 'values']);

        expect($exitCode)->toBe(0);
        expect($output)->toContain('en,values,quantity,2');
        expect(str_contains($output, 'messages,'))->toBeFalse();
    });

    it('excludes configured groups from the export', function (): void {
        config(['lingua.excluded_groups' => ['values']]);

        [$exitCode, $output] = runIeExport();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('en,messages,welcome,Welcome!');
        expect(str_contains($output, 'values,'))->toBeFalse();
    });

    it('writes the CSV to a file when --output is given', function (): void {
        $outputPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lingua-export-test.csv';

        [$exitCode, $output] = runIeExport(['--output' => $outputPath]);

        expect($exitCode)->toBe(0);
        expect(File::exists($outputPath))->toBeTrue();
        expect(File::get($outputPath))->toContain('en,messages,welcome,Welcome!');
        expect($output)->toContain('Exported');
    });
});

describe('json driver export', function (): void {
    beforeEach(function (): void {
        config([
            'lingua.translation_driver' => 'json',
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        writeIeJsonCatalog([
            'welcome' => 'Welcome!',
            'greeting' => 'Hello, :name!',
            'auth.login' => 'Flat login',
            'quantity' => 2,
        ], 'en');

        writeIeJsonCatalog(['welcome' => 'Bienvenue!'], 'fr');
    });

    it('exports flat JSON keys with an empty group', function (): void {
        [$exitCode, $output] = runIeExport();

        expect($exitCode)->toBe(0);
        expect($output)->toContain('en,,welcome,Welcome!');
        expect($output)->toContain('en,,auth.login,Flat login');
        expect($output)->toContain('en,,quantity,2');
        expect($output)->toContain('fr,,welcome,Bienvenue!');
    });

    it('ignores --groups for the JSON driver', function (): void {
        [$exitCode, $output] = runIeExport(['--groups' => 'messages']);

        expect($exitCode)->toBe(0);
        expect($output)->toContain('en,,welcome,Welcome!');
    });
});

describe('php driver import', function (): void {
    beforeEach(function (): void {
        config([
            'lingua.translation_driver' => 'php',
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        writeIePhpCatalog([
            'messages' => ['welcome' => 'Welcome!', 'greeting' => 'Hello, :name!'],
        ], 'en');
    });

    it('imports new keys as additions without overwrite', function (): void {
        $csv = "locale,group,key,value\nen,messages,farewell,Goodbye!\n";
        $path = writeIeCsvFile($csv);

        [$exitCode, $output] = runIeImport($path);

        expect($exitCode)->toBe(0);
        expect($output)->toContain('Additions (1):')
            ->and($output)->toContain('locale=en group=messages key=farewell value=Goodbye!');
        expect(File::get(lang_path('en/messages.php')))->toContain("'farewell' => 'Goodbye!'");
        expect(File::get(lang_path('en/messages.php')))->toContain("'welcome' => 'Welcome!'");
    });

    it('reports existing keys as conflicts without --overwrite and leaves files unchanged', function (): void {
        $csv = "locale,group,key,value\nen,messages,welcome,Changed!\n";
        $path = writeIeCsvFile($csv);

        [$exitCode, $output] = runIeImport($path);

        expect($exitCode)->toBe(0);
        expect($output)->toContain('Conflicts (1)')
            ->and($output)->toContain('existing values not changed');
        expect(File::get(lang_path('en/messages.php')))->toContain("'welcome' => 'Welcome!'");
        expect(File::get(lang_path('en/messages.php')))->not->toContain("'welcome' => 'Changed!'");
    });

    it('updates existing values when --overwrite is given', function (): void {
        $csv = "locale,group,key,value\nen,messages,welcome,Changed!\n";
        $path = writeIeCsvFile($csv);

        [$exitCode, $output] = runIeImport($path, ['--overwrite' => true]);

        expect($exitCode)->toBe(0);
        expect($output)->toContain('Updates (1):');
        expect(File::get(lang_path('en/messages.php')))->toContain("'welcome' => 'Changed!'");
    });

    it('performs no filesystem writes in dry-run mode', function (): void {
        $csv = "locale,group,key,value\nen,messages,newkey,New value\n";
        $path = writeIeCsvFile($csv);

        [$exitCode, $output] = runIeImport($path, ['--dry-run' => true]);

        expect($exitCode)->toBe(0);
        expect($output)->toContain('Mode: dry-run (no writes)')
            ->and($output)->toContain('no files were written');
        expect(File::get(lang_path('en/messages.php')))->not->toContain('newkey');
    });

    it('reports invalid rows as actionable errors', function (): void {
        $csv = "locale,group,key,value\n,messages,welcome,Bad\n";
        $path = writeIeCsvFile($csv);

        [$exitCode, $output] = runIeImport($path);

        expect($exitCode)->toBe(1);
        expect($output)->toContain('Invalid rows (1):')
            ->and($output)->toContain('Locale is required.');
    });

    it('rejects unsupported locales', function (): void {
        $csv = "locale,group,key,value\nde,messages,welcome,Willkommen\n";
        $path = writeIeCsvFile($csv);

        [$exitCode, $output] = runIeImport($path);

        expect($exitCode)->toBe(1);
        expect($output)->toContain('Locale "de" is not supported.');
    });

    it('rejects duplicate locale/group/key rows within the import file', function (): void {
        $csv = "locale,group,key,value\nen,messages,welcome,One\nen,messages,welcome,Two\n";
        $path = writeIeCsvFile($csv);

        [$exitCode, $output] = runIeImport($path);

        expect($exitCode)->toBe(1);
        expect($output)->toContain('Duplicate rows (1) within the import file:');
    });

    it('rejects invalid PHP group names', function (): void {
        $csv = "locale,group,key,value\nen,../evil,welcome,Bad\n";
        $path = writeIeCsvFile($csv);

        [$exitCode, $output] = runIeImport($path);

        expect($exitCode)->toBe(1);
        expect($output)->toContain('Invalid rows (1):');
    });

    it('requires an existing input file', function (): void {
        [$exitCode, $output] = runIeImport(sys_get_temp_dir().DIRECTORY_SEPARATOR.'does-not-exist.csv');

        expect($exitCode)->toBe(1);
        expect($output)->toContain('does not exist.');
    });
});

describe('json driver import', function (): void {
    beforeEach(function (): void {
        config([
            'lingua.translation_driver' => 'json',
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        writeIeJsonCatalog(['welcome' => 'Welcome!', 'greeting' => 'Hello, :name!'], 'en');
    });

    it('imports new keys into the JSON file', function (): void {
        $csv = "locale,group,key,value\nen,,farewell,Goodbye!\n";
        $path = writeIeCsvFile($csv);

        [$exitCode, $output] = runIeImport($path);

        expect($exitCode)->toBe(0);
        $decoded = json_decode(File::get(lang_path('en.json')), true);
        expect($decoded['farewell'])->toBe('Goodbye!');
        expect($decoded['welcome'])->toBe('Welcome!');
    });

    it('rejects group values for the JSON driver', function (): void {
        $csv = "locale,group,key,value\nen,messages,welcome,Bad\n";
        $path = writeIeCsvFile($csv);

        [$exitCode, $output] = runIeImport($path);

        expect($exitCode)->toBe(1);
        expect($output)->toContain('JSON driver does not support translation groups.');
    });
});

describe('round-trip', function (): void {
    beforeEach(function (): void {
        config([
            'lingua.translation_driver' => 'php',
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        writeIePhpCatalog([
            'messages' => ['welcome' => 'Welcome!', 'greeting' => 'Hello, :name!'],
            'values' => ['quantity' => 2],
        ], 'en');
    });

    it('export followed by import preserves catalog values and key paths', function (): void {
        [$exitCode, $csv] = runIeExport(['--locale' => 'en']);
        expect($exitCode)->toBe(0);

        // Remove the source catalog so import must recreate it.
        File::deleteDirectory(lang_path('en'));

        $path = writeIeCsvFile($csv);
        [$exitCode, $output] = runIeImport($path, ['--overwrite' => true]);

        expect($exitCode)->toBe(0);
        expect(File::exists(lang_path('en/messages.php')))->toBeTrue();
        expect(File::exists(lang_path('en/values.php')))->toBeTrue();

        $messages = require lang_path('en/messages.php');
        $values = require lang_path('en/values.php');

        expect($messages)->toEqual([
            'welcome' => 'Welcome!',
            'greeting' => 'Hello, :name!',
        ]);
        expect($values)->toEqual(['quantity' => 2]);
    });

    it('nested dotted keys survive export and import', function (): void {
        writeIePhpCatalog([
            'messages' => ['welcome' => 'Welcome!', 'nested' => ['deep' => 'Deep value']],
        ], 'en');

        [$exitCode, $csv] = runIeExport(['--locale' => 'en']);
        expect($exitCode)->toBe(0);

        File::deleteDirectory(lang_path('en'));

        $path = writeIeCsvFile($csv);
        [$exitCode, $output] = runIeImport($path, ['--overwrite' => true]);

        expect($exitCode)->toBe(0);
        $messages = require lang_path('en/messages.php');

        expect($messages['nested']['deep'])->toBe('Deep value');
    });
});
