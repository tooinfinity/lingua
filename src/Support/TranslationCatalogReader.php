<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\File;
use JsonException;
use stdClass;
use TooInfinity\Lingua\Exceptions\MalformedTranslationFileException;

/**
 * Reads raw translation catalogs for a locale without the default-locale
 * fallback, using the same driver parsing and key semantics as runtime
 * translation loading and catalog validation.
 *
 * @internal
 */
final readonly class TranslationCatalogReader
{
    /**
     * @return array<string, array{group: string|null, key: string, value: mixed}>
     */
    public function __construct(
        private Application $app,
    ) {}

    /**
     * Load the raw catalog for a locale without the default-locale fallback.
     *
     * @return array<string, mixed>
     *
     * @throws JsonException
     * @throws MalformedTranslationFileException
     */
    public function rawCatalog(string $locale): array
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
     * Flatten a raw catalog into resolvable dotted keys.
     *
     * @param  array<string, mixed>  $catalog
     * @return array<string, array{group: string|null, key: string, value: mixed}>
     */
    public function flattenCatalog(array $catalog): array
    {
        $jsonDriver = $this->app->make(ConfigRepository::class)->get('lingua.translation_driver', 'php') === 'json';

        /** @var array<string, array{group: string|null, key: string, value: mixed}> $result */
        $result = [];

        if ($jsonDriver) {
            foreach ($catalog as $key => $value) {
                if (! str_contains($key, '.')) {
                    continue;
                }

                $result[$key] = [
                    'group' => null,
                    'key' => $key,
                    'value' => $value,
                ];
            }

            $this->flatten($catalog, null, '', $result);

            return $result;
        }

        foreach ($catalog as $group => $values) {
            if (! is_array($values)) {
                continue;
            }

            $this->flatten($values, $group, '', $result);
        }

        return $result;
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
        $catalog = $this->convertJsonValue((array) $decoded);

        return $catalog;
    }

    private function convertJsonValue(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $result = [];

        foreach ($value as $key => $item) {
            if ($item instanceof stdClass) {
                $result[$key] = $this->convertJsonValue((array) $item);
            } elseif (is_array($item)) {
                $result[$key] = $this->convertJsonValue($item);
            } else {
                $result[$key] = $item;
            }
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
}
