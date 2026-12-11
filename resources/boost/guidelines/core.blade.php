# Lingua

Lingua is a Laravel package that resolves the active locale, loads application translation files, applies default-locale fallback, and exposes a frontend-neutral translation payload. It supports PHP 8.4+, Laravel 12/13, and Inertia Laravel 2/3. The PHP package requires `inertiajs/inertia-laravel`; React is not a PHP runtime dependency.

## Install and configure

Install with `composer require tooinfinity/lingua`, then run `php artisan lingua:install` to publish `config/lingua.php`. The service provider is auto-discovered. Configure supported locales in `lingua.locales`; `lingua.default` must be supported, and when it is `null` the application locale captured at provider registration is used. Use the published config and the installed package's `vendor/tooinfinity/lingua/docs/installation.md` for available options and defaults.

Translation files belong to the host application's `lang` directory:

- PHP driver (default): `lang/{locale}/{group}.php`, returning arrays; the payload's `translations` map is keyed by group filename.
- JSON driver: `lang/{locale}.json`, containing a JSON object; nested objects become maps. JSON has no group-loading API.

Lingua reads these application paths directly; it does not automatically include Laravel framework translations, package namespaces, or other registered translation paths. Missing keys are recursively filled from the default locale while current-locale values take precedence. Missing files produce empty translations; malformed JSON raises `MalformedTranslationFileException`.

## Locale resolution and switching

Locale candidates are checked in this order: session, cookie, optional `Accept-Language` (disabled by default), then configured custom resolvers. The first candidate that normalizes to a supported locale wins; otherwise Lingua uses the configured default or captured application locale. Locale normalization trims whitespace, converts hyphens to underscores, and applies BCP-47 subtag casing. Unsupported resolved/requested locales are not accepted; invalid default configuration raises `UnsupportedLocaleException`.

`Lingua::setLocale()` validates and normalizes the locale, updates Laravel's active locale, and stores it in the configured session key. It queues a cookie only when `lingua.resolvers.cookie.persist_on_set` is enabled. The default locale is a translation fallback, not a later resolver candidate.

Unless disabled with `lingua.routes.enabled`, the package registers `POST /locale`, named `lingua.locale.update`. It validates the requested locale, calls `setLocale()`, and redirects back. `lingua.routes.prefix` and `lingua.routes.middleware` configure the route. The controller may be overridden with the documented `lingua.controller` option. Do not invent a separate route or persistence mechanism when using this endpoint.

## Payload and Inertia

`Lingua::payload()` returns this frontend-neutral contract (the middleware shares it as the Inertia `lingua` page prop):

```json
{
  "locale": "ar",
  "locales": ["en", "fr", "ar"],
  "translations": {"messages": {"welcome": "مرحباً"}},
  "direction": "rtl",
  "isRtl": true,
  "localeSwitchEndpoint": "/locale"
}
```

`localeSwitchEndpoint` is included only when the named `lingua.locale.update` route exists. The `translations` value is grouped by PHP filename for the PHP driver and a map for JSON. Payload calls may limit PHP groups or pass an empty group list; configured `lingua.excluded_groups` filters PHP groups from the public payload, not server-side translation APIs. The canonical contract fixture is maintained in the PHP package at `tests/Fixtures/lingua-contract.json`; keep integrations aligned with it.

The `lingua` middleware is aliased and automatically appended to the configured middleware group (`web` by default). It resolves the request locale, sets Laravel's active locale, and lazily shares the `lingua` payload via Inertia. Applying it with group parameters (for example `lingua:common,validation`) shares those PHP groups; with no parameters it shares all translations. Locale metadata is shared even when no translations are selected. Disable automatic registration with `lingua.middleware.auto_register` if the host application needs to add the middleware itself.

## Pluralization

Plural entries in translation files are maps of CLDR plural categories to messages: `['apples' => ['one' => ':count apple', 'other' => ':count apples']]`. The same map shape works with the PHP and JSON drivers; for the JSON driver, nest it under its key. Select a form with `Lingua::choice($key, $count, $replace = [], $locale = null)`. Category selection uses ICU (`ext-intl`) and otherwise only the English one/other rule, `:count` is always available for replacement, and an undefined selected category falls back to `other` and then to the first defined category. A missing key returns the key unchanged; a value that is not a plural map raises `InvalidPluralDefinitionException`. String translation APIs are unchanged. The React adapter exposes the same contract as `choice()`.

## Frontend integration

The React adapter is the separate `@tooinfinity/lingua-react` package, maintained in `packages/lingua-react` of the Lingua repository. Install it explicitly with `php artisan lingua:install --adapter=react` when using the supported React/Inertia adapter. It consumes the PHP package's shared `lingua` page prop; do not duplicate or reshape the payload contract in application code. See the installed package's `vendor/tooinfinity/lingua/docs/inertia.md` and the [React adapter documentation](https://github.com/tooinfinity/lingua/tree/main/packages/lingua-react#readme).

## Authoritative references

Use the published `config/lingua.php` and the installed package's documentation as the source of truth: `vendor/tooinfinity/lingua/README.md` and `vendor/tooinfinity/lingua/docs/{installation,locale-resolution,translations,inertia,operations}.md`.
