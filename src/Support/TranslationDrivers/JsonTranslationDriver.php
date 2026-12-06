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
     * @return array<string, mixed>
     *
     * @throws FileNotFoundException
     * @throws MalformedTranslationFileException
     */
    public function translationsForLocale(string $locale, string $defaultLocale): array
    {
        $translations = $this->loadTranslationsForLocale($locale);

        if ($defaultLocale === $locale) {
            return $translations;
        }

        $fallbackTranslations = $this->loadTranslationsForLocale($defaultLocale);

        if ($fallbackTranslations === []) {
            return $translations;
        }

        /** @var array<string, mixed> $merged */
        $merged = array_replace_recursive($fallbackTranslations, $translations);

        return $merged;
    }

    /**
     * Load JSON translations for a specific locale.
     *
     * A missing file yields an empty translation set, while a malformed file
     * is reported explicitly so configuration or syntax errors are not hidden.
     *
     * @return array<string, mixed>
     *
     * @throws FileNotFoundException
     * @throws MalformedTranslationFileException
     */
    private function loadTranslationsForLocale(string $locale): array
    {
        $path = $this->app->langPath($locale.'.json');

        if (! File::exists($path)) {
            return [];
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

        return $this->convertJsonObjectToArray($decoded);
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
