<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\File;
use JsonException;
use TooInfinity\Lingua\Exceptions\MalformedTranslationFileException;
use TooInfinity\Lingua\Lingua;

/**
 * Imports CSV interchange rows into translation catalogs.
 *
 * Rows are validated before any change is applied. Existing values are never
 * silently overwritten: an explicit overwrite mode is required to change them.
 * A dry-run performs no filesystem writes and reports every intended change.
 *
 * @internal
 */
final readonly class TranslationCatalogImporter
{
    private const string NO_GROUP_KEY = '__no_group__';

    public function __construct(
        private TranslationCatalogReader $reader,
        private Lingua $lingua,
        private Application $app,
        private ConfigRepository $config,
    ) {}

    /**
     * Parse and import CSV catalog rows.
     *
     * @param  string  $csv  CSV text produced by {@see TranslationCatalogExporter::toCsv()}
     * @param  bool  $dryRun  When true, no filesystem writes are performed
     * @param  bool  $overwrite  When true, existing values may be changed
     *
     * @throws JsonException
     * @throws MalformedTranslationFileException
     */
    public function import(string $csv, bool $dryRun, bool $overwrite): TranslationCatalogImportResult
    {
        $rows = $this->parseCsv($csv);
        $driver = $this->resolveDriver();

        /** @var list<array{locale: string, group: string|null, key: string, value: string}> $valid */
        $valid = [];
        /** @var list<array{row: array{locale: string, group: string|null, key: string, value: string}, reason: string}> $invalid */
        $invalid = [];

        foreach ($rows as $row) {
            $reason = $this->validateRow($row, $driver);
            if ($reason !== null) {
                $invalid[] = ['row' => $row, 'reason' => $reason];

                continue;
            }

            $valid[] = $row;
        }

        /** @var list<array{locale: string, group: string|null, key: string, value: string}> $duplicates */
        $duplicates = [];
        /** @var list<array{locale: string, group: string|null, key: string, value: string}> $unique */
        $unique = [];
        $seen = [];

        foreach ($valid as $row) {
            $signature = $row['locale']."\0".($row['group'] ?? '')."\0".$row['key'];
            if (isset($seen[$signature])) {
                $duplicates[] = $row;

                continue;
            }

            $seen[$signature] = true;
            $unique[] = $row;
        }

        $existing = $this->loadExistingCatalogs(array_unique(array_column($unique, 'locale')));

        /** @var list<array{locale: string, group: string|null, key: string, value: string}> $additions */
        $additions = [];
        /** @var list<array{locale: string, group: string|null, key: string, value: string}> $updates */
        $updates = [];
        /** @var list<array{locale: string, group: string|null, key: string, value: string}> $conflicts */
        $conflicts = [];

        foreach ($unique as $row) {
            $localeRows = $existing[$row['locale']] ?? [];
            $group = $row['group'] ?? null;
            $groupRows = $localeRows[$group ?? self::NO_GROUP_KEY] ?? [];
            $exists = array_key_exists($row['key'], $groupRows);

            if ($exists) {
                if ($overwrite) {
                    $updates[] = $row;
                } else {
                    $conflicts[] = $row;
                }
            } else {
                $additions[] = $row;
            }
        }

        $writesPerformed = false;

        if (! $dryRun && ($additions !== [] || $updates !== [])) {
            $this->writeChanges($driver, [...$additions, ...$updates]);
            $writesPerformed = true;
        }

        return new TranslationCatalogImportResult(
            dryRun: $dryRun,
            writesPerformed: $writesPerformed,
            additions: $additions,
            updates: $updates,
            conflicts: $conflicts,
            invalid: $invalid,
            duplicates: $duplicates,
        );
    }

    /**
     * @return list<array{locale: string, group: string|null, key: string, value: string}>
     */
    public function parseCsv(string $csv): array
    {
        $lines = explode("\n", str_replace("\r\n", "\n", $csv));

        /** @var list<array{locale: string, group: string|null, key: string, value: string}> $rows */
        $rows = [];

        $started = false;

        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }

            $fields = str_getcsv($line);

            if (! $started) {
                $started = true;
                if (isset($fields[0], $fields[1], $fields[2], $fields[3])
                    && $fields[0] === 'locale'
                    && $fields[1] === 'group'
                    && $fields[2] === 'key'
                    && $fields[3] === 'value') {
                    continue;
                }
            }

            $locale = (string) ($fields[0] ?? '');
            $groupRaw = (string) ($fields[1] ?? '');
            $key = (string) ($fields[2] ?? '');
            $value = (string) ($fields[3] ?? '');

            $rows[] = [
                'locale' => $locale,
                'group' => $groupRaw === '' ? null : $groupRaw,
                'key' => $key,
                'value' => $value,
            ];
        }

        return $rows;
    }

    /**
     * @param  array{locale: string, group: string|null, key: string, value: string}  $row
     */
    private function validateRow(array $row, string $driver): ?string
    {
        $locale = $row['locale'];
        $group = $row['group'];
        $key = $row['key'];

        if ($locale === '') {
            return 'Locale is required.';
        }

        if (! $this->lingua->isLocaleSupported($locale)) {
            return sprintf('Locale "%s" is not supported.', $locale);
        }

        if ($key === '') {
            return 'Key is required.';
        }

        if ($driver !== 'json' && $group !== null) {
            $reason = $this->validateGroup($group);
            if ($reason !== null) {
                return $reason;
            }
        }

        if ($driver === 'json' && $group !== null) {
            return 'JSON driver does not support translation groups.';
        }

        return null;
    }

    /**
     * @param  array<string>  $locales
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function loadExistingCatalogs(array $locales): array
    {
        /** @var array<string, array<string, array<string, mixed>>> $catalogs */
        $catalogs = [];

        foreach ($locales as $locale) {
            $catalog = $this->reader->rawCatalog($locale);
            $flattened = $this->reader->flattenCatalog($catalog);

            $byGroup = [];

            foreach ($flattened as $entry) {
                $group = $entry['group'] ?? self::NO_GROUP_KEY;
                $byGroup[$group][$entry['key']] = $entry['value'];
            }

            $catalogs[$locale] = $byGroup;
        }

        return $catalogs;
    }

    /**
     * @param  list<array{locale: string, group: string|null, key: string, value: string}>  $changes
     *
     * @throws JsonException
     * @throws MalformedTranslationFileException
     */
    private function writeChanges(string $driver, array $changes): void
    {
        /** @var array<string, array<string, list<array{key: string, value: mixed}>>> $byLocale */
        $byLocale = [];

        foreach ($changes as $change) {
            $groupKey = $change['group'] ?? self::NO_GROUP_KEY;
            $byLocale[$change['locale']][$groupKey][] = [
                'key' => $change['key'],
                'value' => $this->parseValue($change['value']),
            ];
        }

        $langPath = $this->app->langPath();

        foreach ($byLocale as $locale => $groups) {
            if ($driver === 'json') {
                $flat = [];

                foreach (($groups[self::NO_GROUP_KEY] ?? []) as $change) {
                    $flat[$change['key']] = $change['value'];
                }

                $merged = $this->mergeJsonFlat($locale, $flat);
                File::ensureDirectoryExists($langPath);
                File::put($langPath.'/'.$locale.'.json', json_encode(
                    $merged,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
                )."\n");

                continue;
            }

            foreach ($groups as $group => $groupChanges) {
                if ($group === self::NO_GROUP_KEY) {
                    continue;
                }

                $merged = $this->mergePhpGroup($locale, $group, $groupChanges);
                $directory = $langPath.'/'.$locale;
                File::ensureDirectoryExists($directory);
                File::put($directory.'/'.$group.'.php', '<?php return '.var_export($merged, true).';'."\n");
            }
        }
    }

    /**
     * Merge changes into the existing PHP group catalog and unflatten nested keys.
     *
     * @param  list<array{key: string, value: mixed}>  $changes
     * @return array<string, mixed>
     */
    private function mergePhpGroup(string $locale, string $group, array $changes): array
    {
        $existing = $this->reader->rawCatalog($locale);
        $groupValues = $existing[$group] ?? [];

        if (! is_array($groupValues)) {
            $groupValues = [];
        }

        /** @var array<string, mixed> $groupValues */
        $groupValues = $groupValues;

        foreach ($changes as $change) {
            $this->applyUnflattened($groupValues, $change['key'], $change['value']);
        }

        return $groupValues;
    }

    /**
     * Merge changes into the existing JSON flat catalog for a locale.
     *
     * @param  array<string, mixed>  $changes  key => value
     * @return array<string, mixed>
     */
    private function mergeJsonFlat(string $locale, array $changes): array
    {
        $existing = $this->reader->rawCatalog($locale);

        foreach ($changes as $key => $value) {
            $existing[$key] = $value;
        }

        return $existing;
    }

    /**
     * Apply a dotted key and value into a nested array, preserving literal
     * dotted keys as-is.
     *
     * @param  array<string, mixed>  $values
     */
    private function applyUnflattened(array &$values, string $key, mixed $value): void
    {
        $segments = explode('.', $key);
        $last = array_key_last($segments);
        $cursor = &$values;

        foreach ($segments as $i => $segment) {
            if (str_contains($segment, '.')) {
                $cursor[$segment] = $value;

                return;
            }

            if ($i === $last) {
                $cursor[$segment] = $value;

                return;
            }

            if (! isset($cursor[$segment]) || ! is_array($cursor[$segment])) {
                $cursor[$segment] = [];
            }

            $cursor = &$cursor[$segment];
        }

        unset($cursor);
    }

    private function parseValue(string $value): mixed
    {
        if ($value === '') {
            return '';
        }

        $first = $value[0] ?? '';

        if ($first === '[' || $first === '{') {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);

            if ($decoded !== null) {
                return $decoded;
            }
        }

        return $value;
    }

    private function validateGroup(string $group): ?string
    {
        if ($group === '' || $group === '.' || $group === '..') {
            return sprintf('Translation group "%s" is not a valid group name.', $group);
        }

        if (str_contains($group, '/') || str_contains($group, '\\') || str_contains($group, "\0")) {
            return sprintf('Translation group "%s" contains invalid path characters.', $group);
        }

        if (! preg_match('/^[a-zA-Z0-9_.-]+\\z/', $group)) {
            return sprintf('Translation group "%s" does not match the supported naming convention.', $group);
        }

        return null;
    }

    private function resolveDriver(): string
    {
        $driver = $this->config->get('lingua.translation_driver', 'php');

        return is_string($driver) ? $driver : 'php';
    }
}
