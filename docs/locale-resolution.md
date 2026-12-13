# Locale Resolution and Fallback

This guide explains how Lingua resolves the active locale, how locales are
normalized, and how fallback translations work.

## Architecture

The `TooInfinity\Lingua\Lingua` class owns locale resolution, translation
loading, fallback behavior, and the shared integration contract. Frontend-specific
APIs belong to their respective adapters (for example `@tooinfinity/lingua-react`).

## Resolution lifecycle

`Lingua::getLocale(?Request $request = null)` resolves the locale in this order:

1. **Configured resolvers** — in priority order:
   1. `SessionResolver` reads `config('lingua.resolvers.session.key')` (default
      `'lingua.locale'`) from the session.
   2. `CookieResolver` reads `config('lingua.resolvers.cookie.key')` (default
      `'lingua_locale'`) from the request cookies.
   3. `AcceptLanguageResolver` parses the HTTP `Accept-Language` request header
      (language ranges and quality values), when
      `config('lingua.resolvers.accept_language.enabled')` is `true`
      (default `false`).
   4. Custom resolvers listed in `config('lingua.resolvers.custom')`, in the
      configured order (default `[]`). Each class is resolved through Laravel's
      container, so constructor dependencies are injected.

   Each resolver returns its candidates in preference order. The first candidate
   that normalizes to a supported locale wins.
2. **Default locale** — `config('lingua.default')`, falling back to the
   application locale captured at service-provider registration (`'en'` by
   default) when `null`. The effective default is normalized and validated
   against `lingua.locales` on every lookup, even when a resolver finds a
   locale. An unsupported default throws
   `TooInfinity\Lingua\Exceptions\UnsupportedLocaleException` rather than
   returning a locale absent from `supportedLocales()`.
3. **Normalization** — resolver candidates and the validated default are
   normalized before being returned.

### Resolver precedence example

The optional request argument controls which request supplies request-based
resolver candidates. When provided, Lingua uses that request. When omitted,
Lingua resolves `Illuminate\Http\Request` from Laravel's container. In a
normal HTTP request, this is the active incoming request, so its cookie (and the
`Accept-Language` header when that resolver is enabled) can still be considered
by `getLocale()`.

```php
config(['lingua.locales' => ['en', 'fr']]);

// In a controller, $request is the active incoming request with
// lingua_locale=en. Session wins over cookie either way.
session()->put('lingua.locale', 'fr');
$lingua->getLocale($request); // 'fr'
$lingua->getLocale();         // 'fr'

// With no session locale, the cookie wins whether the request is passed or
// resolved from Laravel's container.
session()->forget('lingua.locale');
$lingua->getLocale($request); // 'en'
$lingua->getLocale();         // 'en'
```

If there is no incoming HTTP request (for example, in a CLI command), there is
no browser cookie or `Accept-Language` header to read. Session and custom
resolvers may still provide a locale; otherwise Lingua uses the configured
default locale:

```php
// In a CLI context with no other resolver candidate:
config(['lingua.default' => 'en']);
$lingua->getLocale(); // 'en'
```

### Adding a custom resolver

Implement `LocaleResolverInterface` and return candidate locales in preference
order from `resolveAll()`. Lingua normalizes candidates and skips unsupported
locales before trying the next candidate or resolver.

```php
<?php

namespace App\Support\Resolvers;

use Illuminate\Http\Request;
use TooInfinity\Lingua\Contracts\LocaleResolverInterface;

final class ProfileLocaleResolver implements LocaleResolverInterface
{
    public function resolve(Request $request): ?string
    {
        return $request->user()?->preferred_locale;
    }

    public function resolveAll(Request $request): array
    {
        $locale = $this->resolve($request);

        return $locale === null ? [] : [$locale];
    }
}
```

Register the class in your published `config/lingua.php` after the built-in
resolver options. Custom resolvers run after session, cookie, and the optional
Accept-Language resolver, so they do not change the built-in precedence:

```php
'resolvers' => [
    // ... session, cookie, and accept_language options
    'custom' => [
        App\Support\Resolvers\ProfileLocaleResolver::class,
    ],
],
```

Laravel's container constructs each custom resolver, including injecting any
constructor dependencies. To give a custom resolver higher priority than a
built-in resolver, use the existing `Lingua` constructor resolver override when
constructing your own instance.

## Supported locales

Supported locales are configured via `config('lingua.locales')` (default `['en']`).
Every resolved or requested locale is validated against this list. Use
`Lingua::supportedLocales()` to retrieve them, and `Lingua::isLocaleSupported()`
to check a single locale.

```php
$lingua->supportedLocales(); // ['en', 'fr', 'es']
$lingua->isLocaleSupported('fr'); // true
$lingua->isLocaleSupported('de'); // false
```

Requesting an unsupported locale through the locale-switch route returns a
validation error (see [route configuration](#route-configuration) below).

## Locale normalization

Locales are normalized to a consistent internal representation:

- Whitespace is trimmed.
- Hyphens are converted to underscores (`en-US` → `en_US`).
- The language is lowercased, script subtags are title-cased, and region subtags
  are uppercased (`EN-hant-us` → `en_Hant_US`).
- Extlang, variant, extension, and private-use subtags are lowercased.
- A locale without additional subtags is lowercased (`FR` → `fr`).

```php
$lingua->normalizeLocale('en-US');       // 'en_US'
$lingua->normalizeLocale('zh-Hant');     // 'zh_Hant'
$lingua->normalizeLocale('sr-Latn');     // 'sr_Latn'
$lingua->normalizeLocale('zh-Hant-TW');  // 'zh_Hant_TW'
$lingua->normalizeLocale(' fr ');        // 'fr'
```

Supported locales are normalized the same way, so `zh_Hant_TW` in
`config('lingua.locales')` matches a session value of `zh-hant-tw`.
`Lingua::supportedLocales()` returns canonical normalized values, regardless of
the spelling used in configuration. Use those same canonical values in Laravel
translation directory and JSON file names, such as `lang/zh_Hant_TW/` and
`lang/zh_Hant_TW.json`; paths are case-sensitive on many production filesystems.

## Default and fallback locale

When no resolver produces a supported locale, Lingua falls back to:

1. `config('lingua.default')` — when set.
2. The application locale captured during service-provider registration — when
   `default` is `null`.
3. `'en'` — when `app.locale` is unset at registration.

The effective default must be present in `config('lingua.locales')`, compared
using Lingua's normal locale normalization. If it is unsupported,
`getLocale()` throws `UnsupportedLocaleException`. This is checked even when a
resolver returns a supported locale, so a bad default configuration fails
deterministically rather than remaining hidden until a request has no match.

The captured application locale remains the fallback even after
`Lingua::setLocale()` or the middleware changes Laravel's active locale.

```php
config(['lingua.default' => null, 'app.locale' => 'de']);
$lingua->getLocale(); // 'de'

$lingua->setLocale('fr');
$lingua->getLocale(); // 'fr'; 'de' remains the fallback locale

config(['lingua.default' => 'fr', 'app.locale' => 'de']);
$lingua->getLocale(); // 'fr'
```

## Fallback translations

When a translation key is missing in the current locale, Lingua fills it from the
default locale. No fallback merge occurs when the current locale already matches
the default locale.

### PHP driver (default)

`Lingua::translationGroup()` and `Lingua::translations()` recursively merge
keyed maps, so current-locale values take precedence and missing keys come from
the default locale. An explicit empty PHP array at a map position clears that
fallback map; an empty group file therefore suppresses that group's default
translations. List-valued entries are replaced as a whole rather than merged by
numeric index, and an empty current-locale list replaces the fallback list:

```php
// lang/en/auth.php
return ['login' => 'Login', 'logout' => 'Logout'];

// lang/fr/auth.php
return ['login' => 'Connexion'];

$lingua->setLocale('fr');
$lingua->translationGroup('auth');
// ['login' => 'Connexion', 'logout' => 'Logout']

// lang/en/menu.php
return ['items' => ['Home', 'Settings']];

// lang/fr/menu.php
return ['items' => ['Accueil']];

$lingua->translationGroup('menu');
// ['items' => ['Accueil']]
```

### JSON driver

`Lingua::translations()` loads `lang/{locale}.json` (nested JSON objects are
returned as associative arrays) and recursively merges the default locale's
file, so current-locale values take precedence. An explicit empty JSON object
(`{}`) clears the corresponding fallback map, including at the top level. JSON
arrays retain their existing recursive, index-based merge behavior, so a shorter
or empty current-locale array does not remove trailing fallback items.

```php
// lang/en.json
{ "Welcome": "Welcome!", "auth": { "login": "Login", "logout": "Logout" } }

// lang/fr.json
{ "Welcome": "Bienvenue!", "auth": { "login": "Connexion" } }

$lingua->setLocale('fr');
$lingua->translations();
// { "Welcome": "Bienvenue!", "auth": { "login": "Connexion", "logout": "Logout" } }
```

A missing translation file yields an empty translation set. A malformed JSON file
throws `TooInfinity\Lingua\Exceptions\MalformedTranslationFileException` rather
than silently falling back.

### Configurable fallback locale chains

Applications can configure multiple fallback locales for a requested locale using
`config('lingua.fallbacks')`. When a translation key is missing in the current
locale, Lingua tries each configured fallback locale in order, stopping at the
first locale that defines the key. The configured default locale always acts as
the terminal fallback unless it is already part of the chain.

```php
// config/lingua.php
'fallbacks' => [
    'fr_CA' => ['fr', 'en'],
    'pt_BR' => ['pt', 'en'],
],
```

Locale codes in keys and values are normalized the same way as `lingua.locales`
(so `fr-CA` matches `fr_CA`). Chain order is deterministic: the requested locale
wins, then each configured fallback in order, then the default locale. Duplicate
locales are removed while preserving order, so circular chains cannot cause
unbounded resolution.

When no chain is configured for a locale, only the default locale is used as the
fallback, preserving the existing behavior:

```php
config(['lingua.locales' => ['en', 'fr', 'fr_CA'], 'lingua.default' => 'en']);
config(['lingua.fallbacks' => ['fr_CA' => ['fr']]]);

$lingua->setLocale('fr-CA');

// 'welcome' comes from fr_CA, 'bye' comes from fr, 'hello' comes from en.
$lingua->translationGroup('messages');
```

This applies to both the PHP and JSON translation drivers.

## Persistence

### Session

The chosen locale is written to the session (`lingua.locale`) by
`Lingua::setLocale()`. It persists across requests for the session lifetime.

### Cookie

A cookie (`lingua_locale`) is only written when
`config('lingua.resolvers.cookie.persist_on_set')` is `true` (default `false`).
When enabled, the cookie lives for
`config('lingua.resolvers.cookie.ttl_minutes')` minutes (default 43200 = 30 days).

```php
// config/lingua.php
'resolvers' => [
    'cookie' => [
        'persist_on_set' => true,
        'ttl_minutes' => 60 * 24 * 30,
    ],
],
```

### Accept-Language

When
`config('lingua.resolvers.accept_language.enabled')` is `true`, Lingua reads the
HTTP `Accept-Language` request header and negotiates the locale against
`config('lingua.locales')`:

- Language ranges are parsed and sorted by quality value (`q`), defaulting to
  `1.0` when omitted. Ranges with `q=0` are excluded as not acceptable.
- Each positive-quality range is tried exactly first, then progressively broader
  subtags (for example, `en-US` then `en`). Candidates are normalized (hyphens
  to underscores, case normalization) via `Lingua::normalizeLocale()` before
  being matched against supported locales.
- The first supported candidate wins; otherwise Lingua falls through to the
  default locale. Wildcard (`*`) ranges are ignored because the resolver does
  not expand them into configured locales.

The resolver is disabled by default, so existing behavior is unchanged unless
opted in:

```php
// config/lingua.php
'resolvers' => [
    'accept_language' => [
        'enabled' => true,
    ],
],
```

## Route configuration

The package registers a `POST /locale` route (name `lingua.locale.update`)
unless `config('lingua.routes.enabled')` is `false`. The route:

- Accepts any locale spelling that normalizes to a configured supported locale,
  matching `Lingua::setLocale()` (for example, `fr-FR`, `fr_FR`, and `FR-fr`
  all select canonical locale `fr_FR`).
- Validates `locale` against the configured supported locales.
- Calls `Lingua::setLocale()` (session + cookie when `persist_on_set` is enabled).
- Redirects back to the previous page.

The prefix and middleware are configurable:

```php
// config/lingua.php
'routes' => [
    'enabled' => true,
    'prefix' => 'api',        // route becomes POST /api/locale
    'middleware' => ['web'],
],
```

A custom controller can replace the default `LinguaLocaleController`:

```php
// config/lingua.php
'controller' => \App\Http\Controllers\LocaleController::class,
```

## Common configuration scenarios

| Scenario | Configuration |
|----------|---------------|
| Single locale | `'locales' => ['en']` |
| Multiple locales with default | `'locales' => ['en', 'fr', 'es'], 'default' => 'en'` |
| Default follows app locale | `'default' => null` (default) |
| Persist locale in cookie | `'resolvers.cookie.persist_on_set' => true` |
| Disable package routes | `'routes.enabled' => false` |
| Prefix routes under `/api` | `'routes.prefix' => 'api'` |
| Stop auto-registering middleware | `'middleware.auto_register' => false` |
