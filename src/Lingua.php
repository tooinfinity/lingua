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
use Illuminate\Support\Facades\Route;
use TooInfinity\Lingua\Contracts\LocaleResolverInterface;
use TooInfinity\Lingua\Exceptions\InvalidPluralDefinitionException;
use TooInfinity\Lingua\Exceptions\InvalidTranslationGroupException;
use TooInfinity\Lingua\Exceptions\MalformedTranslationFileException;
use TooInfinity\Lingua\Exceptions\UnsupportedLocaleException;
use TooInfinity\Lingua\Support\Diagnostics\MissingTranslationDiagnostics;
use TooInfinity\Lingua\Support\Pluralization\PluralRules;
use TooInfinity\Lingua\Support\Pluralization\PluralTranslator;
use TooInfinity\Lingua\Support\Resolvers\AcceptLanguageResolver;
use TooInfinity\Lingua\Support\Resolvers\CookieResolver;
use TooInfinity\Lingua\Support\Resolvers\SessionResolver;
use TooInfinity\Lingua\Support\TranslationDrivers\JsonTranslationDriver;
use TooInfinity\Lingua\Support\TranslationDrivers\PhpTranslationDriver;

final readonly class Lingua
{
    private string $applicationDefaultLocale;

    private PhpTranslationDriver $phpTranslationDriver;

    private JsonTranslationDriver $jsonTranslationDriver;

    private PluralTranslator $pluralTranslator;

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
        $this->phpTranslationDriver = new PhpTranslationDriver($this->app);
        $this->jsonTranslationDriver = new JsonTranslationDriver($this->app);
        $this->pluralTranslator = new PluralTranslator(
            new PluralRules,
            fn (string $locale): array => $this->loadTranslationsForLocale($locale),
        );
    }

    /**
     * Get the current locale.
     *
     * @throws BindingResolutionException
     */
    public function getLocale(?Request $request = null): string
    {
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
        $normalizedLocale = $this->normalizeLocale($locale);

        if (! in_array($normalizedLocale, $supportedLocales, true)) {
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
     * Select and format a plural form for a translation key.
     *
     * A plural definition is a map of CLDR plural categories to strings, for
     * example ['one' => ':count apple', 'other' => ':count apples']. The active
     * locale selects the category, and the definition arrives through the
     * configured translation driver. `:count` is always available for
     * replacement; other replacement values follow Laravel's `:placeholder`
     * convention.
     *
     * A missing key returns the key unchanged. When the selected category is
     * not defined, the `other` form is used; when `other` is also missing, the
     * first defined category in canonical order is used.
     *
     * @param  array<string, string|int|float>  $replace
     *
     * @throws BindingResolutionException
     * @throws InvalidPluralDefinitionException
     */
    public function choice(string $key, int|float $count, array $replace = [], ?string $locale = null): string
    {
        $normalizedLocale = $this->normalizeLocale($locale ?? $this->getLocale());

        return $this->pluralTranslator->choice($key, $count, $replace, $normalizedLocale);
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
        $chain = $this->fallbackChain($this->getLocale());

        $groups = [];

        foreach ($chain as $chainLocale) {
            $groups = array_unique(array_merge($groups, $this->phpTranslationDriver->groupsForLocale($chainLocale)));
        }

        sort($groups);

        return $groups;
    }

    /**
     * Register a callback for translation keys that remain unresolved.
     *
     * Reports are emitted only when `lingua.diagnostics.enabled` is `true`.
     * Each key is reported once per locale for the current request lifecycle,
     * and a report never includes interpolation values.
     *
     * @param  callable(string $key, string $locale, string|null $group): void  $callback
     */
    public function onMissingTranslation(callable $callback): void
    {
        /** @var MissingTranslationDiagnostics $diagnostics */
        $diagnostics = $this->app->make(MissingTranslationDiagnostics::class);

        $diagnostics->onMissingTranslation($callback);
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
     * @return array{locale: string, locales: array<string>, translations: array<string, mixed>, direction: string, isRtl: bool, localeSwitchEndpoint?: string, localeMetadata: array<string, array{displayName: string, nativeName: string, direction: string}>}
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

        $localeMetadata = $this->localeMetadata();

        // Resolve the active locale's direction once through the shared
        // implementation, so metadata.direction, direction, and isRtl stay
        // consistent regardless of whether a metadata override is configured.
        $direction = $this->resolveDirection($locale);
        $isRtl = $direction === 'rtl';

        $payload = [
            'locale' => $locale,
            'locales' => $this->supportedLocales(),
            'translations' => $translations,
            'direction' => $direction,
            'isRtl' => $isRtl,
            'localeMetadata' => $localeMetadata,
        ];

        if (Route::has('lingua.locale.update')) {
            $payload['localeSwitchEndpoint'] = route('lingua.locale.update', [], false);
        }

        return $payload;
    }

    /**
     * Get normalized display metadata for every supported locale.
     *
     * Metadata is limited to supported locales and never implicitly enables a
     * locale — `lingua.locales` remains the source of truth. Entries for
     * unsupported locales are ignored. Missing optional fields fall back to
     * predictable defaults: `display_name` and `native_name` default to the
     * locale code, and `direction` defaults to the direction derived from
     * `lingua.rtl_locales`. A valid configured `direction` is honored; in the
     * payload it is used for `direction`, `isRtl`, and `localeMetadata` alike,
     * so all three stay consistent.
     *
     * @return array<string, array{displayName: string, nativeName: string, direction: string}>
     *
     * @throws BindingResolutionException
     */
    public function localeMetadata(): array
    {
        $configured = $this->normalizedLocaleMetadataConfig();

        $metadata = [];

        foreach ($this->supportedLocales() as $locale) {
            /** @var array<string, mixed> $entry */
            $entry = $configured[$locale] ?? [];
            $metadata[$locale] = $this->normalizeLocaleMetadata($locale, $entry);
        }

        return $metadata;
    }

    /**
     * Check if a locale uses right-to-left text direction.
     *
     * When no locale is provided, checks the current locale.
     * Supports both full locale codes (ar_SA) and base language codes (ar).
     *
     * A configured per-locale metadata `direction` overrides the
     * `lingua.rtl_locales` fallback; see {@see resolveDirection()}.
     */
    public function isRtl(?string $locale = null): bool
    {
        return $this->resolveDirection($locale ?? $this->getLocale()) === 'rtl';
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
     *
     * A configured per-locale metadata `direction` overrides the
     * `lingua.rtl_locales` fallback; see {@see resolveDirection()}.
     */
    public function getDirection(?string $locale = null): string
    {
        return $this->resolveDirection($locale ?? $this->getLocale());
    }

    /**
     * Resolve and validate the default locale, falling back to the application locale captured at startup.
     *
     * @throws BindingResolutionException
     * @throws UnsupportedLocaleException When the effective default is not supported
     */
    public function getDefaultLocale(): string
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
     * Get normalized locale metadata config keyed by normalized locale code.
     *
     * Hyphenated metadata keys (en-US) are normalized like
     * `lingua.locales` so they match the canonical underscore representation
     * used by supported locales.
     *
     * @return array<string, array<string, mixed>>
     *
     * @throws BindingResolutionException
     */
    private function normalizedLocaleMetadataConfig(): array
    {
        /** @var ConfigRepository $config */
        $config = $this->app->make(ConfigRepository::class);

        /** @var array<string, mixed> $configured */
        $configured = $config->get('lingua.locale_metadata', []);

        /** @var array<string, array<string, mixed>> $normalizedConfigured */
        $normalizedConfigured = [];

        foreach ($configured as $key => $entry) {
            /** @var array<string, mixed> $entry */
            $entry = (array) $entry;
            $normalizedConfigured[$this->normalizeLocale($key)] = $entry;
        }

        return $normalizedConfigured;
    }

    /**
     * Resolve the effective text direction for a locale.
     *
     * A valid configured per-locale metadata `direction` is honored and takes
     * precedence; otherwise the direction is derived from `lingua.rtl_locales`.
     * This single implementation is used by {@see isRtl()}, {@see getDirection()},
     * {@see localeMetadata()}, and {@see payload()}, so all direction-sensitive
     * APIs stay consistent.
     *
     * @throws BindingResolutionException
     */
    private function resolveDirection(string $locale): string
    {
        $configured = $this->normalizedLocaleMetadataConfig();

        $normalized = $this->normalizeLocale($locale);
        /** @var array<string, mixed> $entry */
        $entry = (array) ($configured[$normalized] ?? []);
        $direction = $entry['direction'] ?? null;

        if (is_string($direction) && in_array($direction, ['ltr', 'rtl'], true)) {
            return $direction;
        }

        // Fall back to rtl_locales-based direction (existing behavior).
        $baseLanguage = $this->extractBaseLanguage($locale);

        return in_array($baseLanguage, $this->getRtlLocales(), true) ? 'rtl' : 'ltr';
    }

    /**
     * Load all translations for a specific locale using the configured driver.
     *
     * @return array<string, mixed>
     *
     * @throws BindingResolutionException
     * @throws FileNotFoundException
     * @throws MalformedTranslationFileException
     */
    private function loadTranslationsForLocale(string $locale): array
    {
        $chain = $this->fallbackChain($locale);

        if ($this->usesJsonTranslationDriver()) {
            return $this->jsonTranslationDriver->translationsForLocale($locale, $chain);
        }

        return $this->phpTranslationDriver->translationsForLocale($locale, $chain);
    }

    /**
     * Load specific translation groups for a locale.
     *
     * @param  array<string>  $groups
     * @return array<string, mixed>
     *
     * @throws BindingResolutionException
     * @throws InvalidTranslationGroupException
     */
    private function loadGroupsForLocale(array $groups, string $locale): array
    {
        if ($groups === [] || $this->usesJsonTranslationDriver()) {
            return [];
        }

        return $this->phpTranslationDriver->translationsForGroups(
            $groups,
            $locale,
            $this->fallbackChain($locale),
        );
    }

    /**
     * Load one translation group for a specific locale.
     *
     * @return array<string, mixed>
     *
     * @throws BindingResolutionException
     * @throws InvalidTranslationGroupException
     */
    private function loadGroupForLocale(string $group, string $locale): array
    {
        if ($this->usesJsonTranslationDriver()) {
            return [];
        }

        return $this->phpTranslationDriver->translationGroup(
            $group,
            $locale,
            $this->fallbackChain($locale),
        );
    }

    /**
     * Build the ordered fallback translation chain for a locale.
     *
     * The chain starts with the requested locale, followed by any configured
     * fallback locales for that locale (in configured order), and ends with the
     * default locale when it is not already present. Duplicates are removed
     * while preserving order, which prevents circular fallback chains from
     * causing unbounded resolution. When no chain is configured, the result is
     * just the requested locale plus the default locale, preserving the
     * existing behavior.
     *
     * @return array<int, string>
     *
     * @throws BindingResolutionException
     */
    private function fallbackChain(string $locale): array
    {
        /** @var ConfigRepository $config */
        $config = $this->app->make(ConfigRepository::class);

        /** @var array<string, array<int, string>> $configuredFallbacks */
        $configuredFallbacks = $config->get('lingua.fallbacks', []);

        $chain = [$locale];

        foreach ($configuredFallbacks as $chainLocale => $fallbackLocales) {
            if ($this->normalizeLocale($chainLocale) !== $locale) {
                continue;
            }

            foreach ($fallbackLocales as $fallbackLocale) {
                $normalized = $this->normalizeLocale($fallbackLocale);

                if (! in_array($normalized, $chain, true)) {
                    $chain[] = $normalized;
                }
            }

            break;
        }

        $defaultLocale = $this->getDefaultLocale();

        if (! in_array($defaultLocale, $chain, true)) {
            $chain[] = $defaultLocale;
        }

        return $chain;
    }

    private function usesJsonTranslationDriver(): bool
    {
        /** @var ConfigRepository $config */
        $config = $this->app->make(ConfigRepository::class);

        return $config->get('lingua.translation_driver', 'php') === 'json';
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

    /**
     * Normalize one locale's metadata entry, applying documented defaults.
     *
     * A valid configured `direction` is honored and stays consistent with the
     * payload's `direction` and `isRtl` fields; when omitted or invalid, the
     * direction derived from `lingua.rtl_locales` is used instead.
     *
     * @param  array<string, mixed>  $entry
     * @return array{displayName: string, nativeName: string, direction: string}
     */
    private function normalizeLocaleMetadata(string $locale, array $entry): array
    {
        $displayName = array_key_exists('display_name', $entry)
            ? $entry['display_name']
            : $locale;
        $nativeName = array_key_exists('native_name', $entry)
            ? $entry['native_name']
            : $locale;

        if (! is_string($displayName)) {
            $displayName = $locale;
        }

        if (! is_string($nativeName)) {
            $nativeName = $locale;
        }

        $direction = $entry['direction'] ?? null;
        if (! is_string($direction) || ! in_array($direction, ['ltr', 'rtl'], true)) {
            $direction = $this->resolveDirection($locale);
        }

        return [
            'displayName' => $displayName,
            'nativeName' => $nativeName,
            'direction' => $direction,
        ];
    }
}
