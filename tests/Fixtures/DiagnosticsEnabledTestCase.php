<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Tests\Fixtures;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\File;
use TooInfinity\Lingua\Lingua;
use TooInfinity\Lingua\Tests\TestCase;

/**
 * Boots the package with missing translation diagnostics enabled so the
 * translator hook is registered during provider boot, and provides helpers for
 * the diagnostics expectations.
 */
abstract class DiagnosticsEnabledTestCase extends TestCase
{
    /**
     * Collected reports.
     *
     * @var list<array{key: string, locale: string, group: string|null}>
     */
    private array $reports = [];

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        /** @var Repository $config */
        $config = $app['config'];

        $config->set('lingua.diagnostics.enabled', true);
    }

    /**
     * Register a callback that collects reports.
     */
    protected function collectMissingTranslations(): void
    {
        app(Lingua::class)->onMissingTranslation(function (string $key, string $locale, ?string $group): void {
            $this->reports[] = [
                'key' => $key,
                'locale' => $locale,
                'group' => $group,
            ];
        });
    }

    /**
     * Get and clear the collected reports.
     *
     * @return list<array{key: string, locale: string, group: string|null}>
     */
    protected function missingTranslationReports(): array
    {
        $reports = $this->reports;
        $this->reports = [];

        return $reports;
    }

    /**
     * Write a PHP translation group file for a locale.
     *
     * @param  array<string, mixed>  $lines
     */
    protected function writeTranslationGroup(string $locale, string $group, array $lines): void
    {
        $path = lang_path($locale);

        File::ensureDirectoryExists($path);
        File::put($path.'/'.$group.'.php', '<?php return '.var_export($lines, true).';');
    }

    /**
     * Point diagnostics logging at a file channel and return the file path.
     */
    protected function useDiagnosticsLogFile(bool|string $target): string
    {
        $logPath = lang_path('diagnostics.log');

        config([
            'logging.channels.lingua-diagnostics' => [
                'driver' => 'single',
                'path' => $logPath,
                'level' => 'warning',
            ],
            'logging.default' => 'lingua-diagnostics',
            'lingua.diagnostics.log' => $target,
        ]);

        return $logPath;
    }
}
