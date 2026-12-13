<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support\TranslationDrivers;

use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\File;
use TooInfinity\Lingua\Exceptions\InvalidTranslationGroupException;

/**
 * Loads grouped PHP translations and applies PHP-specific fallback semantics.
 *
 * @internal
 */
final readonly class PhpTranslationDriver
{
    public function __construct(private Application $app) {}

    /**
     * @param  array<int, string>  $chain  Ordered fallback locales, most specific first
     * @return array<string, mixed>
     *
     * @throws FileNotFoundException
     */
    public function translationsForLocale(string $locale, array $chain): array
    {
        $translations = $this->loadTranslationsForLocale($chain[0]);

        foreach (array_slice($chain, 1) as $fallbackLocale) {
            $fallbackTranslations = $this->loadTranslationsForLocale($fallbackLocale);

            if ($fallbackTranslations === []) {
                continue;
            }

            $translations = $this->mergeFallbackGroups($fallbackTranslations, $translations);
        }

        return $translations;
    }

    /**
     * @param  array<string>  $groups
     * @param  array<int, string>  $chain  Ordered fallback locales, most specific first
     * @return array<string, mixed>
     *
     * @throws InvalidTranslationGroupException
     */
    public function translationsForGroups(array $groups, string $locale, array $chain): array
    {
        $translations = [];

        foreach ($groups as $group) {
            $this->validateTranslationGroup($group);

            $groupTranslations = $this->applyFallbackForGroup(
                $group,
                $this->loadTranslationGroup($chain[0], $group),
                $chain,
            );

            if ($groupTranslations !== null) {
                $translations[$group] = $groupTranslations;
            }
        }

        return $translations;
    }

    /**
     * @param  array<int, string>  $chain  Ordered fallback locales, most specific first
     * @return array<string, mixed>
     *
     * @throws InvalidTranslationGroupException
     */
    public function translationGroup(string $group, string $locale, array $chain): array
    {
        $this->validateTranslationGroup($group);

        $translations = $this->loadTranslationGroup($chain[0], $group);

        return $this->applyFallbackForGroup($group, $translations, $chain) ?? [];
    }

    /**
     * Get PHP translation group file names available for a locale.
     *
     * @return array<string>
     */
    public function groupsForLocale(string $locale): array
    {
        $path = $this->app->langPath($locale);

        if (! File::isDirectory($path)) {
            return [];
        }

        $groups = [];
        $files = File::files($path);

        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                $groups[] = $file->getFilenameWithoutExtension();
            }
        }

        return $groups;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadTranslationsForLocale(string $locale): array
    {
        $path = $this->app->langPath($locale);

        if (! File::isDirectory($path)) {
            return [];
        }

        $translations = [];

        foreach (File::files($path) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $key = $file->getFilenameWithoutExtension();
            $content = require $file->getPathname();

            if (is_array($content)) {
                $translations[$key] = $content;
            }
        }

        return $translations;
    }

    /**
     * @param  array<string, mixed>  $fallbackTranslations
     * @param  array<string, mixed>  $translations
     * @return array<string, mixed>
     */
    private function mergeFallbackGroups(array $fallbackTranslations, array $translations): array
    {
        foreach ($fallbackTranslations as $group => $fallbackGroupTranslations) {
            if (! is_array($fallbackGroupTranslations)) {
                continue;
            }

            if (! isset($translations[$group]) || ! is_array($translations[$group])) {
                $translations[$group] = $fallbackGroupTranslations;

                continue;
            }

            /** @var array<string, mixed> $groupTranslations */
            $groupTranslations = $translations[$group];

            $translations[$group] = $this->mergeFallbackValues($fallbackGroupTranslations, $groupTranslations);
        }

        return $translations;
    }

    /**
     * @param  array<string, mixed>|null  $translations  Current-locale group translations, or null
     * @param  array<int, string>  $chain  Ordered fallback locales, most specific first
     * @return array<string, mixed>|null
     */
    private function applyFallbackForGroup(string $group, ?array $translations, array $chain): ?array
    {
        foreach (array_slice($chain, 1) as $fallbackLocale) {
            $fallbackTranslations = $this->loadTranslationGroup($fallbackLocale, $group);

            if ($fallbackTranslations === null) {
                continue;
            }

            if ($fallbackTranslations === []) {
                continue;
            }

            if ($translations === null) {
                $translations = $fallbackTranslations;

                continue;
            }

            $translations = $this->mergeFallbackValues($fallbackTranslations, $translations);
        }

        /** @var array<string, mixed>|null $translations */
        return $translations;
    }

    /**
     * Recursively merge keyed translation maps while replacing lists as a whole.
     *
     * @param  array<string|int, mixed>  $fallbackValues
     * @param  array<string|int, mixed>  $currentValues
     * @return array<string|int, mixed>
     */
    private function mergeFallbackValues(array $fallbackValues, array $currentValues): array
    {
        if (($fallbackValues !== [] && array_is_list($fallbackValues))
            || ($currentValues !== [] && array_is_list($currentValues))) {
            return $currentValues;
        }

        if ($currentValues === [] && $fallbackValues !== []) {
            return [];
        }

        foreach ($currentValues as $key => $currentValue) {
            if (! array_key_exists($key, $fallbackValues)) {
                $fallbackValues[$key] = $currentValue;

                continue;
            }

            $fallbackValue = $fallbackValues[$key];

            if (is_array($fallbackValue)
                && is_array($currentValue)
                && ! array_is_list($fallbackValue)
                && ! array_is_list($currentValue)) {
                $fallbackValues[$key] = $this->mergeFallbackValues($fallbackValue, $currentValue);

                continue;
            }

            $fallbackValues[$key] = $currentValue;
        }

        return $fallbackValues;
    }

    /**
     * @throws InvalidTranslationGroupException
     */
    private function validateTranslationGroup(string $group): void
    {
        if ($group === '') {
            throw new InvalidTranslationGroupException('Translation group name cannot be empty.');
        }

        // Reject path separators and null bytes before constructing a path.
        if (str_contains($group, '/')
            || str_contains($group, '\\')
            || str_contains($group, "\0")) {
            throw new InvalidTranslationGroupException(
                sprintf('Translation group "%s" contains invalid path characters.', $group),
            );
        }

        // Reject current-directory and parent-directory traversal segments.
        if ($group === '.' || $group === '..') {
            throw new InvalidTranslationGroupException(
                sprintf('Translation group "%s" is not a valid group name.', $group),
            );
        }

        // Enforce the supported translation-group naming convention.
        if (! preg_match('/^[a-zA-Z0-9_.-]+\\z/', $group)) {
            throw new InvalidTranslationGroupException(
                sprintf('Translation group "%s" does not match the supported naming convention.', $group),
            );
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadTranslationGroup(string $locale, string $group): ?array
    {
        $translationDirectory = $this->app->langPath($locale);
        $path = $translationDirectory.'/'.$group.'.php';

        $resolvedPath = realpath($path);
        $resolvedDirectory = realpath($translationDirectory);

        // Only load files that resolve inside their locale directory.
        if ($resolvedPath === false || $resolvedDirectory === false) {
            return null;
        }

        if ($resolvedPath !== $resolvedDirectory
            && ! str_starts_with($resolvedPath, $resolvedDirectory.DIRECTORY_SEPARATOR)) {
            return null;
        }

        $content = require $path;

        if (! is_array($content)) {
            return null;
        }

        /** @var array<string, mixed> $content */
        return $content;
    }
}
