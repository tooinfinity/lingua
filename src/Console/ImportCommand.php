<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\File;
use TooInfinity\Lingua\Lingua;
use TooInfinity\Lingua\Support\TranslationCatalogImporter;
use TooInfinity\Lingua\Support\TranslationCatalogImportResult;
use TooInfinity\Lingua\Support\TranslationCatalogReader;

use function Laravel\Prompts\error;
use function sprintf;

/**
 * Artisan command that imports translation catalogs from a CSV interchange
 * format produced by `lingua:export`.
 *
 * Existing values are never silently overwritten; the `--overwrite` option is
 * required to change them. Use `--dry-run` to report intended changes without
 * writing any files.
 */
final class ImportCommand extends Command
{
    protected $signature = 'lingua:import
        {input : Path to the CSV file to import}
        {--dry-run : Report intended changes without writing any files}
        {--overwrite : Allow changing existing translated values}';

    protected $description = 'Import translation catalogs from a CSV interchange format';

    public function handle(
        TranslationCatalogReader $reader,
        Lingua $lingua,
        Application $app,
        ConfigRepository $config,
    ): int {
        $path = $this->argument('input');

        if (! is_string($path) || $path === '') {
            error('CSV file path is invalid.');

            return self::FAILURE;
        }

        if (! File::exists($path)) {
            error(sprintf('CSV file "%s" does not exist.', $path));

            return self::FAILURE;
        }

        $csv = File::get($path);

        $importer = new TranslationCatalogImporter(
            $reader,
            $lingua,
            $app,
            $config,
        );

        $result = $importer->import(
            $csv,
            $this->option('dry-run') === true,
            $this->option('overwrite') === true,
        );

        $this->render($result);

        if ($result->invalid !== [] || $result->duplicates !== []) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function render(TranslationCatalogImportResult $result): void
    {
        $this->newLine();
        $this->components->info('Translation catalog import');
        $this->components->info(sprintf('Mode: %s', $result->dryRun ? 'dry-run (no writes)' : 'apply'));
        $this->components->info(sprintf('Changes: %d', $result->changeCount()));
        $this->newLine();

        if ($result->additions !== []) {
            $this->components->info(sprintf('Additions (%d):', count($result->additions)));
            $this->renderRows($result->additions);
            $this->newLine();
        }

        if ($result->updates !== []) {
            $this->components->info(sprintf('Updates (%d):', count($result->updates)));
            $this->renderRows($result->updates);
            $this->newLine();
        }

        if ($result->conflicts !== []) {
            $this->components->error(sprintf('Conflicts (%d) - existing values not changed (use --overwrite):', count($result->conflicts)));
            $this->renderRows($result->conflicts);
            $this->newLine();
        }

        if ($result->invalid !== []) {
            $this->components->error(sprintf('Invalid rows (%d):', count($result->invalid)));
            foreach ($result->invalid as $invalid) {
                $row = $invalid['row'];
                $this->line(sprintf(
                    '  [invalid] locale=%s group=%s key=%s - %s',
                    $row['locale'],
                    $row['group'] ?? '-',
                    $row['key'],
                    $invalid['reason'],
                ));
            }
            $this->newLine();
        }

        if ($result->duplicates !== []) {
            $this->components->error(sprintf('Duplicate rows (%d) within the import file:', count($result->duplicates)));
            $this->renderRows($result->duplicates);
            $this->newLine();
        }

        if ($result->hasChanges()) {
            $this->components->info($result->dryRun
                ? 'Dry-run complete: no files were written. Re-run without --dry-run to apply.'
                : 'Import complete: catalog files were written.');
        } elseif ($result->hasIssues()) {
            $this->line('No changes would be applied.');
        } else {
            $this->components->info('Nothing to import.');
        }

        $this->newLine();
    }

    /**
     * @param  list<array{locale: string, group: string|null, key: string, value: string}>  $rows
     */
    private function renderRows(array $rows): void
    {
        foreach ($rows as $row) {
            $this->line(sprintf(
                '  locale=%s group=%s key=%s value=%s',
                $row['locale'],
                $row['group'] ?? '-',
                $row['key'],
                $this->truncate($row['value'], 60),
            ));
        }
    }

    private function truncate(string $value, int $length): string
    {
        if (mb_strlen($value) <= $length) {
            return $value;
        }

        return mb_substr($value, 0, $length).'…';
    }
}
