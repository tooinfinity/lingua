<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use JsonException;
use TooInfinity\Lingua\Lingua;

/**
 * Exports translation catalogs to CSV interchange rows.
 *
 * Each row preserves locale, group, nested key, and value identity so a
 * catalog can be edited in an external tool and re-imported losslessly (as
 * strings). The column order is: locale, group, key, value.
 *
 * @internal
 */
final readonly class TranslationCatalogExporter
{
    public const string CSV_HEADER = 'locale,group,key,value';

    public function __construct(
        private TranslationCatalogReader $reader,
        private Lingua $lingua,
        private ConfigRepository $config,
    ) {}

    /**
     * @param  array<string>|null  $groups
     * @return list<array{locale: string, group: string|null, key: string, value: string}>
     *
     * @throws JsonException
     * @throws \TooInfinity\Lingua\Exceptions\MalformedTranslationFileException
     */
    public function export(?string $locale = null, ?array $groups = null): array
    {
        $locales = $this->resolveLocales($locale);
        $driver = $this->config->get('lingua.translation_driver', 'php');

        /** @var list<array{locale: string, group: string|null, key: string, value: string}> $rows */
        $rows = [];

        foreach ($locales as $locale) {
            $catalog = $this->reader->rawCatalog($locale);
            $flattened = $this->reader->flattenCatalog($catalog);

            foreach ($flattened as $entry) {
                if ($driver !== 'json' && $groups !== null && $entry['group'] !== null
                    && ! in_array($entry['group'], $groups, true)) {
                    continue;
                }

                $rows[] = [
                    'locale' => $locale,
                    'group' => $entry['group'],
                    'key' => $entry['key'],
                    'value' => $this->stringifyValue($entry['value']),
                ];
            }
        }

        return $rows;
    }

    /**
     * Write the given rows as CSV to a string.
     *
     * @param  list<array{locale: string, group: string|null, key: string, value: string}>  $rows
     */
    public function toCsv(array $rows): string
    {
        $lines = [self::CSV_HEADER];

        foreach ($rows as $row) {
            $lines[] = implode(',', [
                $this->escapeCsv($row['locale']),
                $this->escapeCsv($row['group'] ?? ''),
                $this->escapeCsv($row['key']),
                $this->escapeCsv($row['value']),
            ]);
        }

        return implode("\n", $lines)."\n";
    }

    private function escapeCsv(string $value): string
    {
        if (str_contains($value, ',')
            || str_contains($value, '"')
            || str_contains($value, "\n")
            || str_contains($value, "\r")) {
            return '"'.str_replace('"', '""', $value).'"';
        }

        return $value;
    }

    private function stringifyValue(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if ($value === null) {
            return '';
        }

        // Flattened leaf values are always scalar or null, so the branches
        // above handle every reachable case. This cast is defensive only.
        // @phpstan-ignore-next-line cast.string -- unreachable defensive cast
        return (string) $value;
    }

    /**
     * @return list<string>
     */
    private function resolveLocales(?string $locale): array
    {
        /** @var list<string> $supported */
        $supported = $this->lingua->supportedLocales();

        if ($locale === null) {
            return $supported;
        }

        if (! $this->lingua->isLocaleSupported($locale)) {
            return [];
        }

        return [$this->lingua->normalizeLocale($locale)];
    }
}
