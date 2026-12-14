# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).

## [Unreleased]

### Breaking Changes

- None.

### Added

- **Configurable fallback locale chains** - Added `lingua.fallbacks` to configure ordered fallback locales per requested locale (#104). When a translation key is missing in the current locale, Lingua tries each configured fallback in order, stopping at the first locale that defines it, with the configured default locale as the terminal fallback. Chains are normalized, de-duplicated, and cycle-safe, and apply to both the PHP and JSON translation drivers. Without a chain configured, existing default-locale fallback behavior is unchanged.
- **Translation catalog validation command** - Added `php artisan lingua:check` to validate translation catalogs across all configured locales against the reference (default) locale (#102). It detects missing keys, extra keys, incompatible value types, and interpolation-placeholder mismatches, supports both PHP and JSON translation drivers, respects `locales`, `default`, `excluded_groups`, and `translation_driver`, offers human-readable and JSON (`--format=json`) output, and returns a non-zero exit code when validation finds errors so it can run in CI.
- **Type-safe translation definitions** - Added `php artisan lingua:types` to generate deterministic TypeScript definitions from the reference locale for both translation drivers. Generated keys follow runtime lookup semantics (nested paths and literal dotted JSON keys), plural entries become object maps of CLDR forms (so `__()` rejects them and `choice()` is typed), and `--check` detects stale output without writing files. The React adapter accepts the generated catalog through `useTranslations<TranslationMessages>()` for compile-time key and placeholder checks on both `__()` and `choice()` (#103).
- **Opt-in missing translation diagnostics** - Added `lingua.diagnostics.enabled` and `lingua.diagnostics.log` plus `Lingua::onMissingTranslation()` to report translation keys that stay unresolved after lookup and default-locale fallback (#105). Reports include the key, locale, and translation group, are deduplicated per request and locale, never include interpolation values, and stay disabled by default. Diagnostics hook Laravel's translator, so existing `__()` return behavior is unchanged, and a missing-key callback the application already registered keeps working.
- **PHP 8.5 CI coverage** - Extended the compatibility matrix to test PHP 8.5 across supported Laravel/Inertia stacks, operating systems, and dependency preferences (#65).
- **Provider boot-time configuration coverage** - Verify route enablement, prefix, custom controller, route middleware, and middleware-group registration against the router after a fresh provider boot (#60).
- **Inertia response integration coverage** - Added a real Inertia response test for serialized Lingua shared props, locale switching, and partial reloads (#55).
- **Configured locale-switch endpoint in payload** - Publish the URL generated from `lingua.locale.update` in the Inertia payload so adapters can honor custom route prefixes (related to [lingua-react #54](https://github.com/tooinfinity/lingua-react/issues/54)).
- **Shared Inertia payload contract fixture** - Added a canonical JSON payload fixture and middleware contract test to keep the backend payload shape pinned for frontend adapters (related to [lingua-react #53](https://github.com/tooinfinity/lingua-react/issues/53)).
- **Exclude server-only translation groups from middleware payloads** - Added `lingua.excluded_groups` to omit PHP translation groups from eager and lazy Inertia sharing without changing server-side translation access; JSON translation maps are unaffected (#49).
- **Configurable custom locale resolvers** - Register `LocaleResolverInterface` class names in `lingua.resolvers.custom`; Lingua resolves them through Laravel's container after the built-in resolvers, preserving existing precedence (#47).
- **Default-locale fallback in `availableGroups()`** - `Lingua::availableGroups()` now returns the union of translation groups present in the current locale and the default locale (when they differ), deduplicated and sorted, so the result matches the groups resolvable via `translationGroup()` after default-locale fallback (#40).
- **Optional Accept-Language header locale resolver** - Added `AcceptLanguageResolver` that negotiates the locale from the HTTP `Accept-Language` request header (language ranges and quality values) against `config('lingua.locales')`. Enabled via `config('lingua.resolvers.accept_language.enabled')` (default `false`), so existing behavior is unchanged (#39).
- **Configurable locale metadata** - Added optional per-locale display metadata via `lingua.locale_metadata` (`display_name`, `native_name`, `direction`), exposed in the Inertia payload under `localeMetadata` and limited to supported locales (#108). Metadata does not implicitly enable a locale; omitted fields fall back to documented defaults, and `direction` defaults to the value derived from `lingua.rtl_locales` so it stays consistent with the payload's `direction` and `isRtl` fields.

### Changed

- **Facade payload return annotation** - Documented the optional `localeSwitchEndpoint` field in the facade's `payload()` return shape for accurate IDE completion and static analysis (#97).
- **Locale-switch documentation** - Updated the React examples to use the payload's `localeSwitchEndpoint` and documented configured route-prefix and legacy payload behavior (#96).
- **Explicit empty-map fallback behavior** - Empty PHP maps/groups and JSON objects now override the corresponding default-locale maps; missing keys still fall back and existing list behavior is unchanged (#95).
- **Translation payload value contract** - Documented and tested nested JSON-compatible maps, lists, and scalar leaves across PHP translation sources and the Inertia payload (#94; coordinated with `@tooinfinity/lingua-react`).
- **Removed redundant locale resolution work** - `getLocale()` no longer performs a discarded config lookup, and `validateLocale()` compares against the already-normalized supported locale list (#66).
- **Clarified translation source compatibility** - Documented that PHP and JSON payloads read only application `lang` files, not Laravel's framework, additional-path, or package-namespace sources; added the `lang:publish` workaround and regression coverage for framework translations (#64).
- **Isolated translation driver logic** - Moved PHP and JSON loading, validation, decoding, and fallback behavior into focused internal drivers while preserving the public `Lingua` API and existing behavior (#63).

### Fixed

- **Testbench translation fixture isolation** - Translation tests now use uniquely scoped temporary language directories with teardown cleanup, preventing fixtures from overwriting or deleting Testbench's shared language files (#62).
- **React adapter installation process** - Run package-manager installs from the Laravel application's base path with a 10-minute timeout, and report timeout or process-start failures as friendly installer errors (#61).
- **Request-bound cookie resolution documentation** - Clarified that omitting the request argument uses Laravel's container-bound current request in HTTP contexts, while CLI/no-request contexts have no incoming browser cookie; updated precedence examples and added a regression test (#59).
- **Inertia locale consistency** - Shared payload metadata and translations now use Laravel's active locale when Inertia evaluates the lazy props, including locale changes later in the request (#58).
- **Unsupported default locale validation** - The effective default locale is now validated against `lingua.locales`; an unsupported `lingua.default` or captured `app.locale` throws `UnsupportedLocaleException` instead of silently returning a locale absent from `supportedLocales()` (#57).
- **BCP-47 script casing during locale normalization** - Locale normalization now preserves canonical script casing and region casing across multi-subtag locales (for example, `zh-Hant-TW` → `zh_Hant_TW`), keeping locale matching, frontend values, and translation file paths consistent (#56).
- **Laravel/Inertia CI compatibility matrix** - Added explicit test jobs for Laravel 12 + Inertia 2 + Testbench 10 and Laravel 13 + Inertia 3 + Testbench 11 across Ubuntu and Windows with lowest/stable dependency preferences; job names now identify the tested combination (#54).
- **List-valued PHP translation fallback** - PHP fallback merging now replaces current-locale lists as a whole instead of combining values by numeric index, while retaining recursive fallback for keyed maps. Eager and lazy PHP translation loading behave consistently (#53).
- **Reproducible Composer CI dependencies** - Committed `composer.lock` and updated stable CI jobs to install the pinned dependency set; the blocking security audit now targets production dependencies only (#50).
- **Locale-switch spelling normalization** - The `POST /locale` endpoint now accepts hyphenated, underscored, and case-variant spellings for supported locales, matching `Lingua::setLocale()` behavior (#48).
- **Accept-Language locale negotiation** - The opt-in resolver now excludes ranges with `q=0` and falls back through progressively broader language subtags (for example, `en-US` to `en`), preserving quality and header ordering (#46).
- **Nested JSON translations and fallback** - JSON translation objects, including nested objects, are now returned as associative arrays, and fallback recursively fills missing nested keys from the default locale (#45).
- **Default-locale fallback with inferred defaults** - When `lingua.default` is `null`, Lingua now keeps using the application locale configured at startup for translation fallback, even after `setLocale()` or middleware changes the active locale. `availableGroups()` includes groups from both the active and default locales (#44).
- **Missing runtime dependency** - `inertiajs/inertia-laravel` is now declared as a runtime `require` dependency instead of `require-dev`, preventing a fatal `Class "Inertia\Inertia" not found` error for consumers who install Lingua without Inertia (#38).

## [1.1.0] - 2026-01-21

### Added

- **Lazy loading for translations** - Added page-based translation-group loading, default groups, and in-memory and persistent caching.
- **Translation API endpoints** - Added endpoints to fetch one or multiple translation groups and list available groups.
- **Middleware parameters** - Added support for explicitly selecting groups, such as `lingua:dashboard,notifications`.
- **PageTranslationResolver** - Added mapping from Inertia page names to translation groups, with custom resolver support.
- **TranslationCache** - Added in-memory caching and configurable persistent caching with a TTL.

### Changed

- **README.md** - Rewritten with a concise Quick Start, API reference, and lazy-loading documentation.

## [0.3.0] - 2026-12-01

### Added
- **Laravel 13 and Inertia 3 support** - The package now supports Laravel 12.x and 13.x, and Inertia.js (Laravel adapter) 2.x and 3.x (#18).

### Changed
- **Dropped Laravel 11 support** - Laravel 11 is no longer supported to make room for Laravel 13 and Inertia 3. If you are still on Laravel 11, pin `tooinfinity/lingua` to `^0.2.0` (#18).
- **Install Command** (`php artisan lingua:install`) no longer installs `@tooinfinity/lingua-react` unconditionally. The core installer now only publishes the Laravel configuration. Install the React adapter explicitly with `php artisan lingua:install --adapter=react` (#24).
- **Middleware-driven lazy loading** now respects the configured `translation_driver` instead of always loading groups through the PHP driver (#19). Request groups with middleware parameters such as `lingua:dashboard,common`.

### Fixed
- **Default locale normalization** - Locales are normalized consistently (e.g. `en-us` → `en_US`) so resolver matching and fallback behave predictably (#21).
- **JSON translation loader** - Malformed JSON translation files are now reported via `MalformedTranslationFileException` (identifying the file and parse error) instead of being silently treated as an empty translation set. Missing files still return an empty set and valid empty objects load as expected (#23).

### Removed
- **Legacy lazy-loading configuration and page auto-detection** - In 0.3.0, the `lazy_loading` configuration and Inertia page-name-to-group auto-detection described in 0.2.0 were removed. Lazy loading is now requested with middleware group parameters (for example, `lingua:dashboard,common`); see the [translation loading guide](./docs/translations.md#middleware-driven-lazy-loading).

### Security
- **Translation-group path traversal protection** - Translation-group names are validated (`^[a-zA-Z0-9_.-]+$`, no `/`, `\`, null bytes, `.`, or `..`) and the resolved path is checked with `realpath()` to confirm it stays inside the intended locale directory, blocking path traversal and symlink escape. Invalid names throw `InvalidTranslationGroupException` (#22).

## [0.2.0] - 2026-01-21

### Added
- **Install Command** (`php artisan lingua:install`)
  - Publishes the Lingua configuration file automatically
  - Auto-detects package manager (npm, yarn, pnpm, bun) by checking lock files
  - Installs `@tooinfinity/lingua-react` React companion package
  - Provides informative console output with progress indicators
  - Graceful error handling with clear failure messages

- **Locale Management**
  - `Lingua::getLocale()` - Get the current locale from session/cookie
  - `Lingua::setLocale($locale)` - Set and persist locale in session
  - `Lingua::supportedLocales()` - Get array of configured supported locales
  - `Lingua::translations()` - Load all PHP/JSON translation files for current locale
  - `Lingua::isRtl()` - Check if locale uses right-to-left text direction
  - `Lingua::getDirection()` - Get text direction ('ltr' or 'rtl')

- **Locale Resolvers**
  - `SessionResolver` - Resolves locale from session storage
  - `CookieResolver` - Resolves locale from cookie
  - `LocaleResolverInterface` - Contract for custom resolvers

- **Middleware** (`lingua`)
  - Automatically applies locale from session to application
  - Register via route middleware alias
  - Auto-register to middleware group (configurable)

- **Inertia.js Integration**
  - Shares locale, supported locales, and translations with Inertia pages
  - Seamless React integration via `@tooinfinity/lingua-react` package

- **Configuration** (`config/lingua.php`)
  - `locales` - Define array of supported locales
  - `default` - Set default locale (falls back to `app.locale` if null)
  - `resolvers.session.key` - Customize session storage key for locale
  - `resolvers.cookie.key` - Customize cookie name for locale
  - `resolvers.cookie.persist_on_set` - Auto-set cookie when locale changes
  - `routes.enabled` - Enable/disable package routes
  - `routes.prefix` - Route prefix configuration
  - `routes.middleware` - Route middleware configuration
  - `translation_driver` - Support for 'php' and 'json' drivers
  - `rtl_locales` - Configure RTL language codes

- **Facade** (`Lingua`)
  - Convenient static access to all Lingua methods

- **Routes**
  - `POST /locale` - Endpoint for switching locales (configurable prefix)

- **React Package** (`@tooinfinity/lingua-react`)
  - `useTranslations()` hook for accessing translations in React components
  - Full TypeScript support
  - At the time of the 0.2.0 release, listed compatibility with React 18 & 19 and Inertia.js 1.x & 2.x; see the [README support matrix](./README.md#supported-versions) for currently supported Laravel and Inertia versions.

- **Comprehensive Test Suite**
  - Feature tests for middleware, locale switching, install command, route configuration
  - Unit tests for Lingua class, Facade, resolvers, RTL detection

### Changed
- **README.md** - Completely rewritten for simplicity
  - Clear Quick Start guide
  - Concise API reference
  - Explicit lazy loading documentation
  - JSON translation documentation
