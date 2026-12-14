<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\File;
use TooInfinity\Lingua\Lingua;
use TooInfinity\Lingua\Support\TranslationCatalogExporter;
use TooInfinity\Lingua\Support\TranslationCatalogReader;

use function Laravel\Prompts\info;
use function sprintf;

/**
 * Artisan command that exports translation catalogs to a CSV interchange
 * format so teams can edit translations in external tools.
 */
final class ExportCommand extends Command
{
    protected $signature = 'lingua:export
        {--output= : Write the CSV to this path instead of standard output}
        {--locale= : Export only this locale}
        {--groups= : Export only these groups (comma-separated, PHP driver only)}';

    protected $description = 'Export translation catalogs to a CSV interchange format';

    public function handle(
        TranslationCatalogReader $reader,
        Lingua $lingua,
        ConfigRepository $config,
    ): int {
        $exporter = new TranslationCatalogExporter($reader, $lingua, $config);

        $localeOption = $this->option('locale');
        $groupsOption = $this->option('groups');

        $groups = $this->parseGroups(is_string($groupsOption) ? $groupsOption : null);

        $rows = $exporter->export(
            is_string($localeOption) ? $localeOption : null,
            $groups,
        );

        $csv = $exporter->toCsv($rows);

        $output = $this->option('output');

        if (is_string($output) && $output !== '') {
            $path = $this->resolveOutputPath($output);

            File::ensureDirectoryExists(dirname($path));
            File::put($path, $csv);

            info(sprintf('Exported %d row(s) to %s', count($rows), $path));

            return self::SUCCESS;
        }

        $this->output->write($csv);

        return self::SUCCESS;
    }

    /**
     * @return array<string>|null
     */
    private function parseGroups(?string $groups): ?array
    {
        if (! is_string($groups) || $groups === '') {
            return null;
        }

        return array_values(array_unique(array_map(
            'trim',
            explode(',', $groups),
        )));
    }

    private function resolveOutputPath(string $path): string
    {
        /** @var ConfigRepository $config */
        $config = app(ConfigRepository::class);

        return $this->isAbsolutePath($path) ? $path : base_path($path);
    }

    private function isAbsolutePath(string $path): bool
    {
        return preg_match('#^(?:[A-Za-z]:[\\\\/]|[\\\\/]{2}|/)#', $path) === 1;
    }
}
