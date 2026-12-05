<?php

declare(strict_types=1);

namespace TooInfinity\Lingua;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use JsonException;
use stdClass;
use TooInfinity\Lingua\Contracts\LocaleResolverInterface;
use TooInfinity\Lingua\Exceptions\InvalidTranslationGroupException;
use TooInfinity\Lingua\Exceptions\MalformedTranslationFileException;
use TooInfinity\Lingua\Exceptions\UnsupportedLocaleException;
use TooInfinity\Lingua\Support\Resolvers\AcceptLanguageResolver;
use TooInfinity\Lingua\Support\Resolvers\CookieResolver;
use TooInfinity\Lingua\Support\Resolvers\SessionResolver;

final readonly class Lingua
{
    private string $applicationDefaultLocale;

    /**
     * @param  array<LocaleResolverInterface>|null  $resolvers
     */
    public function __construct(
        private Application $app,
        private ?array $resolvers = null,
        ?string $applicationDefaultLocale = null,
    ) {
        /** @var ConfigRepository $config */
        $config = $this->app->make(ConfigRepository::class);

        /** @var string|null $locale */
        $locale = $applicationDefaultLocale ?? $config->get('app.locale');

        $this->applicationDefaultLocale = $this->normalizeLocale($locale ?? 'en');
    }

    /**
     * Get the current locale.
     *
     * @throws BindingResolutionException
     */
    public function getLocale(?Request $request = null): string
    {
        $this->app->make(ConfigRepository::class);

        $default = $this->getDefaultLocale();
        $resolvedLocale = $this->resolveLocale($request);

        if ($resolvedLocale !== null) {
            return $resolvedLocale;
        }

        return $this->normalizeLocale($default);
    }

    /**
     * @throws BindingResolutionException
     */
    public function setLocale(string $locale): void
    {
        /** @var ConfigRepository $config */
        $config = $this->app->make(ConfigRepository::class);

        /** @var Session $session */
        $session = $this->app->make(Session::class);

        /** @var string $sessionKey */
        $sessionKey = $config->get('lingua.resolvers.session.key', 'lingua.locale');

        $normalizedLocale = $this->normalizeLocale($locale);
        $this->validateLocale($normalizedLocale);

        $session->put($sessionKey, $normalizedLocale);
        $this->app->setLocale($normalizedLocale);

        $this->persistLocaleCookie($config, $normalizedLocale);
    }

    /**
     * Normalize a locale string to a consistent format.
     *
     * Handles common variations:
     * - Converts hyphens to underscores (en-US → en_US)
     * - Normalizes BCP-47 subtag casing (zh-Hant-TW → zh_Hant_TW)
     * - Trims whitespace
     */
    public function normalizeLocale(string $locale): string
    {
        $locale = trim($locale);

        // Replace hyphens with underscores for consistency
        $locale = str_replace('-', '_', $locale);

        $parts = explode('_', $locale);
        $parts[0] = mb_strtolower($parts[0]);

        // Identify conventional BCP-47 script and region positions. Extlang
        // subtags (when present) come before script and region subtags.
        $index = 1;
        if (preg_match('/^[a-z]{2,3}$/i', $parts[0])) {
            $extlangCount = 0;

            while (isset($parts[$index]) && preg_match('/^[a-z]{3}$/i', $parts[$index]) && $extlangCount < 3) {
                $index++;
                $extlangCount++;
            }
        }

        $scriptIndex = null;
        if (isset($parts[$index]) && preg_match('/^[a-z]{4}$/i', $parts[$index])) {
            $scriptIndex = $index++;
        }

        $regionIndex = null;
        if (isset($parts[$index]) && preg_match('/^(?:[a-z]{2}|[0-9]{3})$/i', $parts[$index])) {
            $regionIndex = $index;
        }

        foreach ($parts as $index => $subtag) {
            if ($index === 0) {
                continue;
            }

            if ($index === $scriptIndex) {
                // BCP-47 script subtags use title case (e.g. Hant, Latn).
                $parts[$index] = mb_strtoupper(mb_substr($subtag, 0, 1)).mb_strtolower(mb_substr($subtag, 1));
            } elseif ($index === $regionIndex) {
                // Region subtags use uppercase; numeric regions are unchanged.
                $parts[$index] = mb_strtoupper($subtag);
            } else {
                // Extlang, variant, extension, and private-use subtags use lowercase.
                $parts[$index] = mb_strtolower($subtag);
            }
        }

        return implode('_', $parts);
    }

    /**
     * Validate that a locale is in the supported locales list.
     *
     * @throws UnsupportedLocaleException When the locale is not supported
     * @throws BindingResolutionException
     */
    public function validateLocale(string $locale): void
    {
        $supportedLocales = $this->supportedLocales();

        // Also normalize supported locales for comparison
        $normalizedSupported = array_map(
            $this->normalizeLocale(...),
            $supportedLocales
        );

        $normalizedLocale = $this->normalizeLocale($locale);

        if (! in_array($normalizedLocale, $normalizedSupported, true)) {
            throw new UnsupportedLocaleException($normalizedLocale, $supportedLocales);
        }
    }

    /**
     * Check if a locale is supported.
     *
     * @throws BindingResolutionException
     */
    public function isLocaleSupported(string $locale): bool
    {
        try {
            $this->validateLocale($this->normalizeLocale($locale));

            return true;
        } catch (UnsupportedLocaleException) {
            return false;
        }
    }

    /**
     * @return array<string>
     *
     * @throws BindingResolutionException
     */
    public function supportedLocales(): array
    {
        /** @var ConfigRepository $config */
        $config = $this->app->make(ConfigRepository::class);

        /** @var array<string> $locales */
        $locales = $config->get('lingua.locales', ['en']);

        // Normalize to the canonical internal representation so the active
        // locale, fallback paths, and frontend consumers all use underscores.
        return array_map(
            $this->normalizeLocale(...),
            $locales,
        );
    }

    /**
     * Get translations for the current locale based on the configured driver.
     *
     * Use translationsFor() or translationGroup() for specific groups.
     *
     * @return array<string, mixed>
     *
     * @throws BindingResolutionException
     * @throws FileNotFoundException
     */
    public function translations(): array
    {
        return $this->loadTranslationsForLocale($this->getLocale());
    }

    /**
     * Load translations for specific groups.
     *
     * @param  array<string>  $groups  The translation groups to load
     * @return array<string, mixed>
     *
     * @throws BindingResolutionException
     */
    public function translationsFor(array $groups): array
    {
        return $this->loadGroupsForLocale($groups, $this->getLocale());
    }

    /**
     * Load a single translation group.
     *
     * When the JSON driver is configured, groups are not applicable because JSON
     * translations are stored in a single flat file (lang/{locale}.json). An
     * empty array is returned rather than silently reading PHP translation
     * files, keeping lazy and eager access consistent with the configured driver.
     *
     * @return array<string, mixed>
     *
     * @throws BindingResolutionException
     */
    public function translationGroup(string $group): array
    {
        return $this->loadGroupForLocale($group, $this->getLocale());
    }

    /**
     * Get all available translation groups for the current locale.
     *
     * Includes groups defined in the default locale when it differs from the
     * current locale, so the result matches the groups resolvable via
     * {@see translationGroup()} after default-locale fallback. Group names are
     * deduplicated and sorted.
     *
     * @return array<string>
     *
     * @throws BindingResolutionException
     */
    public function availableGroups(): array
    {
        $locale = $this->getLocale();
        $defaultLocale = $this->getDefaultLocale();

        $groups = $this->groupsForLocale($locale);

        if ($defaultLocale !== $locale) {
            $groups = array_unique(array_merge($groups, $this->groupsForLocale($defaultLocale)));
        }

        sort($groups);

        return $groups;
    }

    /**
     * Get the public Lingua payload for use by application adapters.
     *
     * When groups are omitted, all translations are included. Passing a group
     * list limits PHP translations to those groups; an empty list includes no
     * translations. Configured excluded groups are omitted from PHP payloads
     * but remain available through the server-side translation APIs.
     *
     * @param  array<string>|null  $groups
     * @return array{locale: string, locales: array<string>, translations: array<string, mixed>, direction: string, isRtl: bool, localeSwitchEndpoint?: string}
     *
     * @throws BindingResolutionException
     * @throws FileNotFoundException
     * @throws InvalidTranslationGroupException
     * @throws MalformedTranslationFileException
     */
    public function payload(?array $groups = null, ?string $locale = null): array
    {
        $locale ??= $this->getLocale();

        /** @var ConfigRepository $config */
        $config = $this->app->make(ConfigRepository::class);

        /** @var string $driver */
        $driver = $config->get('lingua.translation_driver', 'php');

        /** @var array<string> $excludedGroups */
        $excludedGroups = $config->get('lingua.excluded_groups', []);

        if ($groups === null) {
            $translations = $this->loadTranslationsForLocale($locale);

            if ($driver !== 'json' && $excludedGroups !== []) {
                $translations = array_diff_key($translations, array_fill_keys($excludedGroups, true));
            }
        } else {
            $groupsToLoad = $groups;

            if ($driver !== 'json' && $excludedGroups !== []) {
                $groupsToLoad = array_values(array_diff($groups, $excludedGroups));
            }

            $translations = $this->loadGroupsForLocale($groupsToLoad, $locale);
        }

        $payload = [
            'locale' => $locale,
            'locales' => $this->supportedLocales(),
            'translations' => $translations,
            'direction' => $this->getDirection($locale),
            'isRtl' => $this->isRtl($locale),
        ];

        if (Route::has('lingua.locale.update')) {
            $payload['localeSwitchEndpoint'] = route('lingua.locale.update', [], false);
        }

        return $payload;
    }

    /**
     * Check if a locale uses right-to-left text direction.
     *
     * When no locale is provided, checks the current locale.
     * Supports both full locale codes (ar_SA) and base language codes (ar).
     */
    public function isRtl(?string $locale = null): bool
    {
        $localeToCheck = $locale ?? $this->getLocale();
        $baseLanguage = $this->extractBaseLanguage($localeToCheck);

        return in_array($baseLanguage, $this->getRtlLocales(), true);
    }

    /**
     * Get the list of configured RTL locales.
     *
     * @return array<string>
     *
     * @throws BindingResolutionException
     */
    public function getRtlLocales(): array
    {
        /** @var ConfigRepository $config */
        $config = $this->app->make(ConfigRepository::class);

        /** @var array<string> $rtlLocales */
        $rtlLocales = $config->get('lingua.rtl_locales', [
            'ar', 'he', 'fa', 'ur', 'ps', 'sd', 'ku', 'ug', 'yi', 'prs', 'dv',
        ]);

        return $rtlLocales;
    }

    /**
     * Get the text direction for a locale.
     *
     * Returns 'rtl' for right-to-left locales, 'ltr' for left-to-right.
     * When no locale is provided, uses the current locale.
     */
    public function getDirection(?string $locale = null): string
    {
        return $this->isRtl($locale) ? 'rtl' : 'ltr';
    }

    /**
     * Load all translations for a specific locale and apply the configured fallback.
     *
     * @return array<string, mixed>
     *
     * @throws BindingResolutionException
     * @throws FileNotFoundException
     * @throws MalformedTranslationFileException
     */
    private function loadTranslationsForLocale(string $locale): array
    {
        /** @var ConfigRepository $config */
        $config = $this->app->make(ConfigRepository::class);

        /** @var string $driver */
        $driver = $config->get('lingua.translation_driver', 'php');

        if ($driver === 'json') {
            $translations = $this->loadJsonTranslationsForLocale($locale);

            return $this->applyFallbackForJson($translations, $locale);
        }

        $translations = $this->loadPhpTranslationsForLocale($locale);

        return $this->applyFallbackForAllGroups($translations, $locale);
    }

    /**
     * Load specific translation groups for a locale.
     *
     * @param  array<string>  $groups
     * @return array<string, mixed>
     *
     * @throws BindingResolutionException
     */
    private function loadGroupsForLocale(array $groups, string $locale): array
    {
        if ($groups === []) {
            return [];
        }

        $translations = [];

        foreach ($groups as $group) {
            $groupTranslations = $this->loadGroupForLocale($group, $locale);
            if ($groupTranslations !== []) {
                $translations[$group] = $groupTranslations;
            }
        }

        return $translations;
    }

    /**
     * Load one translation group for a specific locale.
     *
     * @return array<string, mixed>
     *
     * @throws BindingResolutionException
     */
    private function loadGroupForLocale(string $group, string $locale): array
    {
        /** @var string $driver */
        $driver = $this->app->make(ConfigRepository::class)->get('lingua.translation_driver', 'php');

        // JSON translations use a single flat file and have no concept of
        // groups. Return an empty array instead of silently reading PHP files.
        if ($driver === 'json') {
            return [];
        }

        $this->validateTranslationGroup($group);

        $translations = $this->loadPhpTranslationGroup($locale, $group);

        return $this->applyFallbackForGroup($group, $translations, $locale);
    }

    /**
     * Get the translation group file names available for a given locale.
     *
     * @return array<string>
     */
    private function groupsForLocale(string $locale): array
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
     * Load translations from PHP files in lang/{locale}/*.php for a specific locale.
     *
     * @return array<string, mixed>
     */
    private function loadPhpTranslationsForLocale(string $locale): array
    {
        $path = $this->app->langPath($locale);

        if (! File::isDirectory($path)) {
            return [];
        }

        $translations = [];
        $files = File::files($path);

        foreach ($files as $file) {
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
     * Apply fallback translations for all groups loaded in bulk.
     *
     * @param  array<string, mixed>  $translations
     * @return array<string, mixed>
     *
     * @throws BindingResolutionException
     */
    private function applyFallbackForAllGroups(array $translations, string $currentLocale): array
    {
        $defaultLocale = $this->getDefaultLocale();

        if ($defaultLocale === $currentLocale) {
            return $translations;
        }

        $fallbackTranslations = $this->loadPhpTranslationsForLocale($defaultLocale);

        if ($fallbackTranslations === []) {
            return $translations;
        }

        return $this->mergeFallbackGroups($fallbackTranslations, $translations);
    }

    /**
     * Merge fallback translations with current translations for PHP groups.
     *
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
     * Apply fallback translations for a single group when keys are missing.
     *
     * @param  array<string, mixed>  $translations
     * @return array<string, mixed>
     *
     * @throws BindingResolutionException
     */
    private function applyFallbackForGroup(string $group, array $translations, string $currentLocale): array
    {
        $defaultLocale = $this->getDefaultLocale();

        if ($defaultLocale === $currentLocale) {
            return $translations;
        }

        $fallbackTranslations = $this->loadPhpTranslationGroup($defaultLocale, $group);

        if ($fallbackTranslations === []) {
            return $translations;
        }

        /** @var array<string, mixed> $merged */
        $merged = $this->mergeFallbackValues($fallbackTranslations, $translations);

        return $merged;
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
     * Apply fallback translations for JSON driver.
     *
     * @param  array<string, mixed>  $translations
     * @return array<string, mixed>
     *
     * @throws BindingResolutionException
     */
    private function applyFallbackForJson(array $translations, string $currentLocale): array
    {
        $defaultLocale = $this->getDefaultLocale();

        if ($defaultLocale === $currentLocale) {
            return $translations;
        }

        $fallbackTranslations = $this->loadJsonTranslationsForLocale($defaultLocale);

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
     * @throws BindingResolutionException
     * @throws MalformedTranslationFileException
     */
    private function loadJsonTranslationsForLocale(string $locale): array
    {
        $path = $this->app->langPath($locale.'.json');

        if (! File::exists($path)) {
            return [];
        }

        $content = File::get($path);

        try {
            // Decode without associative arrays so the JSON top-level shape is
            // preserved: objects become stdClass instances while arrays stay
            // arrays. This lets us distinguish a valid empty object ({}) from
            // an invalid empty array ([]), which both decode to [] when
            // associative arrays are enabled.
            $decoded = json_decode($content, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new MalformedTranslationFileException($path, $jsonException->getMessage(), $jsonException->getCode(), $jsonException);
        }

        // A JSON translation file must be a top-level object of key-value pairs.
        // Anything else (an array, scalar, null, etc.) is malformed.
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

    /**
     * Validate a translation group name before it is used to build a file path.
     *
     * Rejects empty names, path separators, null bytes, traversal segments, and
     * any name that does not match the supported translation-group naming
     * convention (alphanumeric characters, underscores, hyphens, and dots).
     *
     * @throws InvalidTranslationGroupException When the group name is invalid
     */
    private function validateTranslationGroup(string $group): void
    {
        if ($group === '') {
            throw new InvalidTranslationGroupException('Translation group name cannot be empty.');
        }

        // Reject path separators and null bytes that could escape the intended
        // locale translation directory.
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
        if (! preg_match('/^[a-zA-Z0-9_.-]+\z/', $group)) {
            throw new InvalidTranslationGroupException(
                sprintf('Translation group "%s" does not match the supported naming convention.', $group),
            );
        }
    }

    /**
     * Load a single PHP translation group for a specific locale.
     *
     * @return array<string, mixed>
     */
    private function loadPhpTranslationGroup(string $locale, string $group): array
    {
        $translationDirectory = $this->app->langPath($locale);
        $path = $translationDirectory.'/'.$group.'.php';

        $resolvedPath = realpath($path);
        $resolvedDirectory = realpath($translationDirectory);

        // Never load a file that does not exist or that resolves outside the
        // intended locale translation directory, blocking path traversal.
        if ($resolvedPath === false || $resolvedDirectory === false) {
            return [];
        }

        if ($resolvedPath !== $resolvedDirectory
            && ! str_starts_with($resolvedPath, $resolvedDirectory.DIRECTORY_SEPARATOR)) {
            return [];
        }

        $content = require $path;

        if (! is_array($content)) {
            return [];
        }

        /** @var array<string, mixed> $content */
        return $content;
    }

    /**
     * Resolve locale using configured resolver classes.
     *
     * Uses SessionResolver and CookieResolver in order of priority.
     * Returns the first supported locale found, or null if none.
     *
     * @throws BindingResolutionException
     */
    private function resolveLocale(?Request $request = null): ?string
    {
        $resolvers = $this->getResolvers();

        if (! $request instanceof Request) {
            $request = $this->app->make(Request::class);
        }

        foreach ($resolvers as $resolver) {
            $candidates = $resolver->resolveAll($request);

            foreach ($candidates as $candidate) {
                $normalized = $this->normalizeLocale($candidate);

                if ($this->isLocaleSupported($normalized)) {
                    return $normalized;
                }
            }
        }

        return null;
    }

    /**
     * Get the locale resolvers.
     *
     * Resolvers are consulted in priority order: session, cookie, then
     * `AcceptLanguageResolver` when enabled via
     * `config('lingua.resolvers.accept_language.enabled')`, followed by any
     * classes configured in `config('lingua.resolvers.custom')`.
     *
     * @return array<LocaleResolverInterface>
     *
     * @throws BindingResolutionException
     */
    private function getResolvers(): array
    {
        if ($this->resolvers !== null) {
            return $this->resolvers;
        }

        $config = $this->app->make(ConfigRepository::class);

        $resolvers = [
            $this->app->make(SessionResolver::class),
            $this->app->make(CookieResolver::class),
        ];

        /** @var bool $acceptLanguageEnabled */
        $acceptLanguageEnabled = $config->get('lingua.resolvers.accept_language.enabled', false);

        if ($acceptLanguageEnabled) {
            $resolvers[] = $this->app->make(AcceptLanguageResolver::class);
        }

        /** @var array<class-string<LocaleResolverInterface>> $customResolverClasses */
        $customResolverClasses = $config->get('lingua.resolvers.custom', []);

        foreach ($customResolverClasses as $resolverClass) {
            $resolvers[] = $this->app->make($resolverClass);
        }

        return $resolvers;
    }

    /**
     * Resolve and validate the default locale, falling back to the application locale captured at startup.
     *
     * @throws BindingResolutionException
     * @throws UnsupportedLocaleException When the effective default is not supported
     */
    private function getDefaultLocale(): string
    {
        /** @var ConfigRepository $config */
        $config = $this->app->make(ConfigRepository::class);

        /** @var string|null $default */
        $default = $config->get('lingua.default');
        $normalizedDefault = $this->normalizeLocale($default ?? $this->applicationDefaultLocale);

        $this->validateLocale($normalizedDefault);

        return $normalizedDefault;
    }

    /**
     * Persist locale to a cookie when enabled in config.
     */
    private function persistLocaleCookie(ConfigRepository $config, string $locale): void
    {
        /** @var bool $enabled */
        $enabled = $config->get('lingua.resolvers.cookie.persist_on_set', false);

        if (! $enabled) {
            return;
        }

        /** @var string $cookieName */
        $cookieName = $config->get('lingua.resolvers.cookie.key', 'lingua_locale');
        /** @var int $ttl */
        $ttl = $config->get('lingua.resolvers.cookie.ttl_minutes', 60 * 24 * 30);

        Cookie::queue($cookieName, $locale, $ttl);
    }

    /**
     * Extract the base language code from a locale string.
     *
     * Examples:
     * - ar_SA → ar
     * - en-US → en
     * - fr → fr
     */
    private function extractBaseLanguage(string $locale): string
    {
        $normalized = $this->normalizeLocale($locale);

        if (str_contains($normalized, '_')) {
            return explode('_', $normalized, 2)[0];
        }

        return $normalized;
    }
}
