<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use JsonException;
use TooInfinity\Lingua\Lingua;
use TooInfinity\Lingua\Support\TranslationCatalogValidator;
use TooInfinity\Lingua\Support\ValidationError;
use TooInfinity\Lingua\Support\ValidationResult;

use function count;
use function in_array;
use function is_string;
use function Laravel\Prompts\error;
use function sprintf;

/**
 * Artisan command that validates translation catalogs across all configured
 * locales.
 *
 * Each non-reference locale is compared against the reference (default)
 * locale. Missing keys, extra keys, incompatible value types and
 * interpolation-placeholder mismatches are reported. The command exits with a
 * non-zero status code when validation finds errors, so it can be run in CI.
 */
final class CheckCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'lingua:check
        {--format= : Output format: text (default) or json}
        {--locale= : Validate only this locale against the reference locale}';

    /**
     * The console command description.
     */
    protected $description = 'Validate translation catalogs across all configured locales';

    /**
     * Execute the console command.
     *
     * @throws JsonException
     */
    public function handle(
        Lingua $lingua,
        TranslationCatalogValidator $validator,
        ConfigRepository $config,
    ): int {
        $format = $this->option('format');
        $format = is_string($format) && $format !== '' ? $format : 'text';

        if (! in_array($format, ['text', 'json'], true)) {
            error('Invalid --format. Supported formats: text, json.');

            return self::FAILURE;
        }

        $locale = $this->option('locale');
        $targetLocale = null;

        if (is_string($locale) && $locale !== '') {
            if (! $lingua->isLocaleSupported($locale)) {
                error(sprintf(
                    'Locale "%s" is not supported. Supported locales: %s',
                    $locale,
                    implode(', ', $lingua->supportedLocales()),
                ));

                return self::FAILURE;
            }

            $targetLocale = $lingua->normalizeLocale($locale);
        }

        $result = $validator->validate($targetLocale);

        if ($format === 'json') {
            return $this->renderJson($result, $config);
        }

        $this->renderText($result, $config);

        return $result->hasErrors() ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Render human-readable output suitable for local use and CI.
     */
    private function renderText(ValidationResult $result, ConfigRepository $config): void
    {
        $driver = $config->get('lingua.translation_driver', 'php');
        $driver = is_string($driver) ? $driver : 'php';

        $this->newLine();
        $this->components->info('Translation catalog validation');
        $this->components->info(sprintf('Reference locale: %s', $result->reference));
        $this->components->info(sprintf('Translation driver: %s', $driver));
        $this->components->info(sprintf('Locales: %s', $result->locales === [] ? 'none' : implode(', ', $result->locales)));
        $this->newLine();

        if (! $result->hasErrors()) {
            $this->components->info('No translation catalog errors found.');

            return;
        }

        $byLocale = [];

        foreach ($result->errors as $error) {
            $byLocale[$error->locale][] = $error;
        }

        foreach ($byLocale as $locale => $localeErrors) {
            $this->components->info(sprintf('locale: %s', $locale));

            foreach ($localeErrors as $error) {
                $this->line(sprintf('  [%s] %s', $error->type, $error->message));
            }

            $this->newLine();
        }

        $this->components->error(sprintf(
            '%d error(s) found across %d locale(s).',
            $result->errorCount(),
            count($byLocale),
        ));
    }

    /**
     * Render machine-readable JSON output.
     */
    private function renderJson(ValidationResult $result, ConfigRepository $config): int
    {
        $payload = [
            'reference' => $result->reference,
            'driver' => $config->get('lingua.translation_driver', 'php'),
            'locales' => $result->locales,
            'passed' => ! $result->hasErrors(),
            'error_count' => $result->errorCount(),
            'errors' => array_map(
                static fn (ValidationError $error): array => [
                    'locale' => $error->locale,
                    'group' => $error->group,
                    'key' => $error->key,
                    'type' => $error->type,
                    'message' => $error->message,
                    ...$error->context,
                ],
                $result->errors,
            ),
        ];

        $this->output->write(json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ));
        $this->output->write("\n");

        return $result->hasErrors() ? self::FAILURE : self::SUCCESS;
    }
}
