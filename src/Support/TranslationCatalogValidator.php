<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\File;
use JsonException;
use stdClass;
use Throwable;
use TooInfinity\Lingua\Exceptions\MalformedTranslationFileException;
use TooInfinity\Lingua\Lingua;

/**
 * Validates translation catalogs across all configured locales.
 *
 * Each non-reference locale is compared against the reference (default)
 * locale using the same catalog/key interpretation rules as runtime
 * translation lookup: nested maps are flattened into dotted keys and, for
 * the JSON driver, a top-level literal key that contains a dot wins over
 * nested traversal so it is never split into a nested path.
 *
 * Catalogs are loaded without the default-locale fallback so that keys
 * missing from a locale can actually be detected.
 *
 * @internal
 */
final readonly class TranslationCatalogValidator
{
    /**
     * Validation error types.
     */
    public const string TYPE_MISSING = 'missing';

    public const string TYPE_EXTRA = 'extra';

    public const string TYPE_TYPE_MISMATCH = 'type_mismatch';

    public const string TYPE_PLACEHOLDER_MISMATCH = 'placeholder_mismatch';

    public const string TYPE_FILE_ERROR = 'file_error';

    public function __construct(
        private Application $app,
        private Lingua $lingua,
    ) {}

    /**
     * Compare every supported locale (except the reference) against the
     * reference locale.
     *
     * @param  string|null  $locale  When set, only this locale is validated
     *
     * @throws JsonException
     */
    public function validate(?string $locale = null): ValidationResult
    {
        $reference = $this->lingua->getDefaultLocale();

        /** @var array<string> $supported */
        $supported = $this->lingua->supportedLocales();

        $targets = $locale === null
            ? array_values(array_diff($supported, [$reference]))
            : (in_array($locale, $supported, true) && $locale !== $reference ? [$locale] : []);

        /** @var list<ValidationError> $errors */
        $errors = [];

        // Load the reference catalog once so a loading failure is attributed to
        // the reference locale rather than to every target locale.
        $referenceCatalog = null;
        try {
            $referenceCatalog = $this->flattenCatalog($this->rawCatalog($reference));
        } catch (Throwable $throwable) {
            $errors[] = $this->fileError($reference, $throwable->getMessage());

            return new ValidationResult($reference, $targets, $errors);
        }

        foreach ($targets as $target) {
            try {
                $errors = [...$errors, ...$this->compare($reference, $referenceCatalog, $target)];
            } catch (Throwable $exception) {
                $errors[] = $this->fileError($target, $exception->getMessage());
            }
        }

        return new ValidationResult($reference, $targets, $errors);
    }

    /**
     * @param  array<string, array{group: string|null, key: string, value: mixed}>  $referenceCatalog
     * @return list<ValidationError>
     */
    private function compare(string $reference, array $referenceCatalog, string $locale): array
    {
        $localeCatalog = $this->flattenCatalog($this->rawCatalog($locale));

        $referenceKeys = array_keys($referenceCatalog);
        $localeKeys = array_keys($localeCatalog);

        $errors = [];

        foreach (array_diff($referenceKeys, $localeKeys) as $key) {
            $entry = $referenceCatalog[$key];

            $errors[] = $this->error(
                $locale,
                $entry['group'],
                $entry['key'],
                self::TYPE_MISSING,
                sprintf('Key "%s" is missing from the "%s" catalog.', $key, $locale),
                ['reference_value' => $entry['value']],
            );
        }

        foreach (array_diff($localeKeys, $referenceKeys) as $key) {
            $entry = $localeCatalog[$key];

            $errors[] = $this->error(
                $locale,
                $entry['group'],
                $entry['key'],
                self::TYPE_EXTRA,
                sprintf('Key "%s" is not present in the reference "%s" catalog.', $key, $reference),
                ['locale_value' => $entry['value']],
            );
        }

        foreach (array_intersect($referenceKeys, $localeKeys) as $key) {
            $referenceEntry = $referenceCatalog[$key];
            $localeEntry = $localeCatalog[$key];

            $referenceValue = $referenceEntry['value'];
            $localeValue = $localeEntry['value'];

            if (gettype($referenceValue) !== gettype($localeValue)) {
                $errors[] = $this->error(
                    $locale,
                    $referenceEntry['group'],
                    $referenceEntry['key'],
                    self::TYPE_TYPE_MISMATCH,
                    sprintf(
                        'Key "%s" has an incompatible value type: %s in the reference "%s" catalog, %s in "%s".',
                        $key,
                        gettype($referenceValue),
                        $reference,
                        gettype($localeValue),
                        $locale,
                    ),
                    [
                        'reference_type' => gettype($referenceValue),
                        'locale_type' => gettype($localeValue),
                        'reference_value' => $referenceValue,
                        'locale_value' => $localeValue,
                    ],
                );

                continue;
            }

            if (is_string($referenceValue) && is_string($localeValue)) {
                $this->comparePlaceholders(
                    $reference,
                    $locale,
                    $referenceEntry['key'],
                    $referenceEntry['group'],
                    $referenceValue,
                    $localeValue,
                    $errors,
                );
            }
        }

        return $errors;
    }

    /**
     * @param  list<ValidationError>  $errors
     */
    private function comparePlaceholders(
        string $reference,
        string $locale,
        string $key,
        ?string $group,
        string $referenceValue,
        string $localeValue,
        array &$errors,
    ): void {
        $referencePlaceholders = $this->extractPlaceholders($referenceValue);
        $localePlaceholders = $this->extractPlaceholders($localeValue);

        $missing = array_values(array_diff($referencePlaceholders, $localePlaceholders));
        $extra = array_values(array_diff($localePlaceholders, $referencePlaceholders));

        if ($missing === [] && $extra === []) {
            return;
        }

        $errors[] = $this->error(
            $locale,
            $group,
            $key,
            self::TYPE_PLACEHOLDER_MISMATCH,
            sprintf(
                'Key "%s%s" has mismatched interpolation placeholders in "%s" (reference "%s").',
                $group !== null ? $group.'.' : '',
                $key,
                $locale,
                $reference,
            ),
            [
                'reference_placeholders' => $referencePlaceholders,
                'locale_placeholders' => $localePlaceholders,
                'missing_placeholders' => $missing,
                'extra_placeholders' => $extra,
            ],
        );
    }

    /**
     * Extract the named interpolation placeholders (`:name`, `:count`) used in
     * a translation message, in order of first appearance.
     *
     * @return array<string>
     */
    private function extractPlaceholders(string $message): array
    {
        $placeholders = [];

        preg_match_all('/:([a-zA-Z_]\w*)/', $message, $matches);

        foreach ($matches[1] as $placeholder) {
            if (! in_array($placeholder, $placeholders, true)) {
                $placeholders[] = $placeholder;
            }
        }

        return $placeholders;
    }

    /**
     * Load the raw catalog for a locale without the default-locale fallback.
     *
     * @return array<string, mixed>
     *
     * @throws JsonException
     * @throws MalformedTranslationFileException
     */
    private function rawCatalog(string $locale): array
    {
        /** @var ConfigRepository $config */
        $config = $this->app->make(ConfigRepository::class);

        /** @var string $driver */
        $driver = $config->get('lingua.translation_driver', 'php');

        $langPath = $this->app->langPath();

        if ($driver === 'json') {
            return $this->jsonCatalog($langPath.'/'.$locale.'.json');
        }

        $catalog = [];
        $directory = $langPath.'/'.$locale;

        if (! File::isDirectory($directory)) {
            return $catalog;
        }

        foreach (File::files($directory) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $content = require $file->getPathname();

            if (! is_array($content)) {
                continue;
            }

            $catalog[$file->getFilenameWithoutExtension()] = $content;
        }

        /** @var array<string> $excludedGroups */
        $excludedGroups = $config->get('lingua.excluded_groups', []);

        if ($excludedGroups !== []) {
            return array_diff_key($catalog, array_fill_keys($excludedGroups, true));
        }

        return $catalog;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     * @throws MalformedTranslationFileException
     */
    private function jsonCatalog(string $path): array
    {
        if (! File::exists($path)) {
            return [];
        }

        $content = File::get($path);

        try {
            // Decode without associative arrays so the top-level JSON shape is
            // preserved and a non-object payload can be detected explicitly.
            $decoded = json_decode($content, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new MalformedTranslationFileException($path, $jsonException->getMessage(), $jsonException->getCode(), $jsonException);
        }

        if (! $decoded instanceof stdClass) {
            throw new MalformedTranslationFileException(
                $path,
                'Expected a JSON object of translation key-value pairs, but '.gettype($decoded).' was found.',
            );
        }

        /** @var array<string, mixed> $catalog */
        $catalog = $this->convertJsonValue($decoded);

        return $catalog;
    }

    /**
     * Recursively convert JSON objects into associative arrays while preserving
     * JSON arrays as indexed arrays and scalar values as-is.
     */
    private function convertJsonValue(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $result = [];

            foreach ((array) $value as $key => $item) {
                $result[$key] = $this->convertJsonValue($item);
            }

            return $result;
        }

        if (is_array($value)) {
            return array_map($this->convertJsonValue(...), $value);
        }

        return $value;
    }

    /**
     * Flatten a raw catalog into resolvable dotted keys.
     *
     * @param  array<string, mixed>  $catalog
     * @return array<string, array{group: string|null, key: string, value: mixed}>
     */
    private function flattenCatalog(array $catalog): array
    {
        $jsonDriver = $this->app->make(ConfigRepository::class)->get('lingua.translation_driver', 'php') === 'json';

        /** @var array<string, array{group: string|null, key: string, value: mixed}> $result */
        $result = [];

        if ($jsonDriver) {
            // For the JSON driver the catalog is a flat map of key => value
            // (values may be nested objects). Flatten the top level directly,
            // with no group. Exact literal dotted keys were registered above
            // and take precedence over nested paths of the same spelling.
            foreach ($catalog as $key => $value) {
                if (! str_contains($key, '.')) {
                    continue;
                }

                // Preserve exact literal dotted keys regardless of value type so
                // missing keys and type mismatches are detected. Nested traversal
                // skips dot-containing keys below, so literal keys always win.
                $result[$key] = [
                    'group' => null,
                    'key' => $key,
                    'value' => $value,
                ];
            }

            $this->flatten($catalog, null, '', $result);

            return $result;
        }

        // For the PHP driver the catalog is grouped: [group => [key => value, ...]].
        foreach ($catalog as $group => $values) {
            if (! is_array($values)) {
                continue;
            }

            $this->flatten($values, $group, '', $result);
        }

        return $result;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<string, array{group: string|null, key: string, value: mixed}>  $result
     */
    private function flatten(array $values, ?string $group, string $localKey, array &$result): void
    {
        foreach ($values as $key => $value) {
            $fullLocalKey = $localKey === '' ? (string) $key : $localKey.'.'.$key;

            // Dot notation can never reach a key that itself contains a dot.
            // Such keys are exact literal keys (e.g. "auth.login") and take
            // precedence over a nested path of the same spelling. Register them
            // at every nesting level so PHP groups and JSON maps alike treat
            // them as resolvable keys.
            if (is_string($key) && str_contains($key, '.')) {
                $fullKey = $group === null ? $fullLocalKey : $group.'.'.$fullLocalKey;

                if (! array_key_exists($fullKey, $result)) {
                    $result[$fullKey] = [
                        'group' => $group,
                        'key' => $fullLocalKey,
                        'value' => $value,
                    ];
                }

                continue;
            }

            if (is_array($value)) {
                $this->flatten($value, $group, $fullLocalKey, $result);

                continue;
            }

            $fullKey = $group === null ? $fullLocalKey : $group.'.'.$fullLocalKey;

            // An exact literal JSON key wins over a nested path of the same
            // spelling, so do not overwrite an entry already registered.
            if (array_key_exists($fullKey, $result)) {
                continue;
            }

            $result[$fullKey] = [
                'group' => $group,
                'key' => $fullLocalKey,
                'value' => $value,
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function error(string $locale, ?string $group, ?string $key, string $type, string $message, array $context = []): ValidationError
    {
        return new ValidationError($locale, $group, $key, $type, $message, $context);
    }

    private function fileError(string $locale, string $message): ValidationError
    {
        return $this->error($locale, null, null, self::TYPE_FILE_ERROR, $message);
    }
}
