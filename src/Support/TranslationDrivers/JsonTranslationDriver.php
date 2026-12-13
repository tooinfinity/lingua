<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support\TranslationDrivers;

use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\File;
use JsonException;
use stdClass;
use TooInfinity\Lingua\Exceptions\MalformedTranslationFileException;

/**
 * Loads a flat JSON translation map and applies JSON-specific fallback semantics.
 *
 * @internal
 */
final readonly class JsonTranslationDriver
{
    public function __construct(private Application $app) {}

    /**
     * @param  array<int, string>  $chain  Ordered fallback locales, most specific first
     * @return array<string, mixed>
     *
     * @throws FileNotFoundException
     * @throws MalformedTranslationFileException
     */
    public function translationsForLocale(string $locale, array $chain): array
    {
        $translations = $this->loadTranslationsForLocale($chain[0]);

        foreach (array_slice($chain, 1) as $fallbackLocale) {
            $fallbackTranslations = $this->loadTranslationsForLocale($fallbackLocale);

            if (! $fallbackTranslations instanceof stdClass) {
                continue;
            }

            if (! $translations instanceof stdClass) {
                $translations = $fallbackTranslations;

                continue;
            }

            /** @var stdClass $merged */
            $merged = $this->mergeFallbackValues($fallbackTranslations, $translations);
            $translations = $merged;
        }

        return $translations instanceof stdClass ? $this->convertJsonObjectToArray($translations) : [];
    }

    /**
     * Load JSON translations for a specific locale.
     *
     * A missing file yields an empty translation set, while a malformed file
     * is reported explicitly so configuration or syntax errors are not hidden.
     *
     * @throws FileNotFoundException
     * @throws MalformedTranslationFileException
     */
    private function loadTranslationsForLocale(string $locale): ?stdClass
    {
        $path = $this->app->langPath($locale.'.json');

        if (! File::exists($path)) {
            return null;
        }

        $content = File::get($path);

        try {
            // Decode without associative arrays so the top-level JSON shape is
            // preserved and an empty object can be distinguished from an array.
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

        return $decoded;
    }

    /**
     * Recursively merge translation maps while preserving empty JSON objects as
     * explicit overrides and retaining array_replace_recursive list behavior.
     *
     * @param  array<array-key, mixed>|stdClass  $fallbackValues
     * @param  array<array-key, mixed>|stdClass  $currentValues
     * @return array<array-key, mixed>|stdClass
     */
    private function mergeFallbackValues(array|stdClass $fallbackValues, array|stdClass $currentValues): array|stdClass
    {
        if ($currentValues instanceof stdClass && get_object_vars($currentValues) === []) {
            return $currentValues;
        }

        $fallbackProperties = $fallbackValues instanceof stdClass ? (array) $fallbackValues : $fallbackValues;
        $currentProperties = $currentValues instanceof stdClass ? (array) $currentValues : $currentValues;
        $merged = $fallbackProperties;

        foreach ($currentProperties as $key => $currentValue) {
            if (! array_key_exists($key, $fallbackProperties)) {
                $merged[$key] = $currentValue;

                continue;
            }

            $fallbackValue = $fallbackProperties[$key];

            if ((is_array($fallbackValue) || $fallbackValue instanceof stdClass)
                && (is_array($currentValue) || $currentValue instanceof stdClass)) {
                $merged[$key] = $this->mergeFallbackValues($fallbackValue, $currentValue);

                continue;
            }

            $merged[$key] = $currentValue;
        }

        if ($fallbackValues instanceof stdClass && $currentValues instanceof stdClass) {
            return (object) $merged;
        }

        return $merged;
    }

    /**
     * Convert a JSON object and any nested objects into associative arrays.
     * JSON arrays remain indexed arrays.
     *
     * @return array<string, mixed>
     */
    private function convertJsonObjectToArray(stdClass $object): array
    {
        /** @var array<string, mixed> $properties */
        $properties = (array) $object;
        $translations = [];

        foreach ($properties as $key => $value) {
            $translations[$key] = $this->convertJsonValue($value);
        }

        return $translations;
    }

    /**
     * Convert nested JSON objects while preserving JSON arrays and scalar values.
     */
    private function convertJsonValue(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            return $this->convertJsonObjectToArray($value);
        }

        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->convertJsonValue($item);
        }

        return $value;
    }
}
