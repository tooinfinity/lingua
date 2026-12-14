# Lingua

[![CI](https://github.com/tooinfinity/lingua/actions/workflows/required-checks.yml/badge.svg)](https://github.com/tooinfinity/lingua/actions/workflows/required-checks.yml)
[![PHP Version](https://img.shields.io/packagist/php-v/tooinfinity/lingua)](https://packagist.org/packages/tooinfinity/lingua)
[![Laravel Version](https://img.shields.io/badge/Laravel-12.x%20%7C%2013.x-red.svg)](https://laravel.com)
[![Latest Stable Version](https://img.shields.io/packagist/v/tooinfinity/lingua)](https://packagist.org/packages/tooinfinity/lingua)
[![Total Downloads](https://img.shields.io/packagist/dt/tooinfinity/lingua)](https://packagist.org/packages/tooinfinity/lingua)
[![License](https://img.shields.io/packagist/l/tooinfinity/lingua)](LICENSE.md)


Share Laravel translations with your Inertia.js + React frontend.

## Supported Versions

| Package | Supported versions |
|---------|--------------------|
| Laravel | 12.x, 13.x |
| Inertia.js (Laravel adapter) | 2.x, 3.x |
| PHP | 8.4+ (CI-tested on 8.4 and 8.5) |

CI tests both supported Laravel/Inertia stacks on PHP 8.4 and 8.5.

Laravel 11 support was dropped in the 0.3.0 release. If you are still on Laravel 11,
pin `tooinfinity/lingua` to `^0.2.0`.

## Quick Start

### 1. Install the Laravel package

```bash
composer require tooinfinity/lingua
php artisan lingua:install
```

This installs the Laravel package and publishes its configuration. It does **not**
install a frontend framework. The service provider is auto-discovered, so no manual
provider registration is required.

### 2. Install a frontend adapter (optional)

Lingua is frontend-agnostic. Choose an adapter that matches your frontend stack and
install it explicitly:

```bash
# React (Inertia.js)
php artisan lingua:install --adapter=react
```

This installs `@tooinfinity/lingua-react` using your detected package manager
(npm, yarn, pnpm, or bun). If your application does not use a frontend adapter,
skip this step — the core package works on its own.

### 3. Configure locales

Edit `config/lingua.php`:

```php
'locales' => ['en', 'fr', 'es'],
```

### 4. Middleware

**The middleware is auto-registered to the `web` group by default.** No action
needed for most apps. To disable auto-registration and add manually, see the
[installation guide](./docs/installation.md#middleware).

### 5. Create translations

```
lang/
├── en/
│   └── messages.php
└── fr/
    └── messages.php
```

```php
// lang/en/messages.php
return [
    'welcome' => 'Welcome!',
    'greeting' => 'Hello, :name!',
];

// lang/fr/messages.php
return [
    'welcome' => 'Bienvenue!',
    'greeting' => 'Bonjour, :name!',
];
```

### 6. Use in React

See the [React adapter documentation](./packages/lingua-react/README.md) for the
`useTranslations()` hook and framework-specific usage.

## Documentation

Detailed guides live in [`docs/`](./docs):

| Guide | Covers |
|-------|--------|
| [Installation and configuration](./docs/installation.md) | Prerequisites, install command, config defaults, middleware |
| [Locale resolution and fallback](./docs/locale-resolution.md) | Resolver precedence, normalization, fallback, persistence, routes |
| [Translation sources and loading](./docs/translations.md) | PHP/JSON formats, drivers, eager vs lazy loading, group APIs |
| [Inertia integration and frontend contract](./docs/inertia.md) | Shared page-prop payload, locale switching, lazy loading |
| [Operational guidance](./docs/operations.md) | Troubleshooting, security constraints, upgrade notes |
| [Type-safe translation definitions](./docs/type-generation.md) | Generating TypeScript types and typed React consumption |

## Architecture

The `lingua` core package owns locale resolution, translation loading, fallback
behavior, and the shared payload contract. The payload schema is
frontend-framework-neutral and is available through `Lingua::payload()`. The
Inertia middleware publishes that same payload to page props. This remains a
Laravel package and currently requires `inertiajs/inertia-laravel` as a runtime
dependency; the React adapter is separate and is not required for non-React use.

| Adapter | Package | Install command |
|---------|---------|-----------------|
| React (Inertia.js) | `@tooinfinity/lingua-react` | `php artisan lingua:install --adapter=react` |

### Repository layout

This repository hosts both packages. Each one keeps its own version, tags,
changelog, and release process.

| Path | Package | Registry |
|------|---------|----------|
| `/` | `tooinfinity/lingua` | Packagist (Composer) |
| `/packages/lingua-react` | `@tooinfinity/lingua-react` | npm |

The Laravel package stays at the repository root, so Composer installation and
Packagist discovery are unchanged. See [CONTRIBUTING.md](CONTRIBUTING.md) for the
commands of each package, and [SEMVER.md](SEMVER.md) for the release and tag
conventions.

Framework-specific behavior lives in separate adapters. The Inertia page-prop
contract shared by `LinguaMiddleware` contains no React- or Vue-specific
assumptions, so the same payload can be consumed by any future adapter without
changing the PHP package.

## Pluralization

Plural entries are maps of CLDR plural categories (`zero`, `one`, `two`, `few`,
`many`, `other`) to messages. Selection follows the active locale's plural
rules, and `:count` is always available for interpolation:

```php
// lang/en/messages.php
return [
    'apples' => ['one' => ':count apple', 'other' => ':count apples'],
];
```

```php
Lingua::choice('messages.apples', 5); // "5 apples"
```

The React adapter exposes the same contract as `choice()` from
`useTranslations()`. See the
[translation sources guide](./docs/translations.md#pluralization) for the
catalog shape, fallback rules, and both drivers.

## Locale Switching

The package registers a locale-switch `POST` route (named
`lingua.locale.update`) which validates the locale against the supported
locales, persists it, and redirects back. Its default path is `/locale`; the
path follows `config('lingua.routes.prefix')` when a prefix is configured. The
middleware is configurable via `config('lingua.routes.middleware')`.

### React: `useLocaleSwitcher()`

`@tooinfinity/lingua-react` exports a headless `useLocaleSwitcher()` hook that
wraps the `POST` to `localeSwitchEndpoint` and tracks the pending visit, so you
don't have to reach for `router.post()` and your own loading state directly.
It renders no markup, so it works with a plain `<select>`, buttons, or any
component library (shadcn/ui, DaisyUI, Radix, Headless UI, ...):

```tsx
import { useLocaleSwitcher } from '@tooinfinity/lingua-react';

function LocaleSwitcher() {
    const { locale, locales, localeMetadata, setLocale, isSwitching } = useLocaleSwitcher();

    return (
        <select
            value={locale}
            disabled={isSwitching}
            onChange={(e) => setLocale(e.target.value)}
        >
            {locales.map((code) => (
                <option key={code} value={code}>
                    {localeMetadata[code]?.displayName ?? code}
                </option>
            ))}
        </select>
    );
}
```

- `setLocale(next)` posts to the shared `localeSwitchEndpoint` and is a no-op
  when `next` already matches the active locale.
- `isSwitching` is `true` for the duration of the Inertia visit, so you can
  disable the control and avoid a double-submit.
- `localeMetadata[code]` gives you `displayName`/`nativeName`/`direction` for
  each supported locale, instead of hand-maintaining your own label map.
- `direction` is the current locale's text direction. The hook does not write
  it to the document itself — synchronize `document.documentElement.lang` with
  `locale` and `dir` with `direction` at the application/layout level (for
  example in your root layout), rather than inside the switcher component.

To build the same control with a styled component instead of a native
`<select>`, swap the markup but keep the hook:

```tsx
// shadcn/ui's Select, for example
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useLocaleSwitcher } from '@tooinfinity/lingua-react';

function LocaleSwitcher() {
    const { locale, locales, localeMetadata, setLocale, isSwitching } = useLocaleSwitcher();

    return (
        <Select value={locale} onValueChange={setLocale} disabled={isSwitching}>
            <SelectTrigger><SelectValue /></SelectTrigger>
            <SelectContent>
                {locales.map((code) => (
                    <SelectItem key={code} value={code}>
                        {localeMetadata[code]?.displayName ?? code}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
```

The shared payload provides `localeSwitchEndpoint` from the registered route,
so both examples follow a configured route prefix (for example,
`/admin/locale`). The field is included when the locale-switch route is
registered; the React adapter falls back to `/locale` when consuming older
payloads that do not include it.

### React: calling the endpoint directly

You can also skip the hook and call `router.post()` yourself, for example if
you need to compose the request with other Inertia visit options:

```tsx
import { router } from '@inertiajs/react';
import { useTranslations } from '@tooinfinity/lingua-react';

function LocaleSwitcher() {
    const { locale, locales, localeSwitchEndpoint } = useTranslations();

    const switchLocale = (newLocale: string) => {
        router.post(localeSwitchEndpoint, { locale: newLocale });
    };

    return (
        <div>
            {locales.map((loc) => (
                <button
                    key={loc}
                    onClick={() => switchLocale(loc)}
                    disabled={loc === locale}
                >
                    {loc.toUpperCase()}
                </button>
            ))}
        </div>
    );
}
```

## Translation Groups (Optional)

Load only the translations needed for a specific request by passing group names
to the middleware. When no groups are provided, Lingua shares all translations.

```php
Route::middleware(['web', 'lingua:common,validation'])->get('/dashboard', function () {
    // ...
});
```

You can also load specific groups manually via `Lingua::translationsFor(['common', 'validation'])`.

## Facade

```php
use TooInfinity\Lingua\Facades\Lingua;

Lingua::getLocale();           // Get current locale
Lingua::setLocale('fr');       // Set locale (optionally persists cookie)
Lingua::supportedLocales();    // Get supported locales
Lingua::translations();        // Get all translations
Lingua::translationsFor(['common', 'validation']); // Get specific groups
Lingua::translationGroup('auth'); // Get a single group
Lingua::choice('messages.apples', 5); // Select a plural form for a count
Lingua::availableGroups();     // List available groups
Lingua::onMissingTranslation($callback); // Report unresolved keys (opt-in)
Lingua::payload();             // Get the composed adapter payload
Lingua::isRtl();               // Is the current locale RTL?
Lingua::getDirection();        // 'ltr' or 'rtl'
```

## Fallback Locale Behavior

When a translation key is missing in the current locale, Lingua automatically
fills it from the default locale. This applies to both PHP translation groups
and JSON translation files. If `lingua.default` is `null`, the application locale
configured at startup is used as the default, even after the active locale
changes. No fallback merge occurs when the current locale already matches the
default locale.

```php
// config/lingua.php
'default' => null, // use app.locale configured at startup
// Or set an explicit fallback locale:
// 'default' => 'en',
```

```php
Lingua::setLocale('fr');

// 'logout' comes from the default locale
Lingua::translationGroup('auth');
// ['login' => 'Connexion', 'logout' => 'Logout']
```

### Configurable fallback locale chains

For finer control, you can configure ordered fallback locales per locale via
`config('lingua.fallbacks')`. When a key is missing in the current locale,
Lingua tries each configured fallback in order, stopping at the first locale
that defines it. The configured default locale is the terminal fallback unless
it is already part of the chain. Locale codes are normalized like
`lingua.locales` (so `fr-CA` matches `fr_CA`), and chains are de-duplicated to
prevent circular fallback loops.

```php
// config/lingua.php
'fallbacks' => [
    'fr_CA' => ['fr', 'en'],
    'pt_BR' => ['pt', 'en'],
],
```

With no chain configured, only the default locale is used as the fallback,
preserving the existing behavior. This applies to both the PHP and JSON
translation drivers. See the
[locale resolution guide](./docs/locale-resolution.md#configurable-fallback-locale-chains)
for details.

## Inertia Page-Prop Contract

`Lingua::payload()` returns the framework-neutral payload. The middleware
shares that same value under the `lingua` key of every Inertia page:

```json
{
  "locale": "en",
  "locales": ["en", "fr", "es"],
  "translations": { "messages": { "welcome": "Welcome!" } },
  "direction": "ltr",
  "isRtl": false,
  "localeMetadata": {
    "en": { "displayName": "English", "nativeName": "English", "direction": "ltr" }
  }
}
```

Frontend adapters consume this payload through Inertia's page props. See the
[Inertia integration guide](./docs/inertia.md) for the full payload shape and
the [React adapter documentation](./packages/lingua-react/README.md) for framework-specific
consumption.

## Translation File Formats

Lingua supports PHP and JSON translation files. Configure the driver in
`config/lingua.php`:

```php
'translation_driver' => 'php', // or 'json'
```

Both drivers load only files from the application's `lang` directory; they do
not automatically include Laravel framework or package translation sources that
`__()` may resolve. See the [translation sources guide](./docs/translations.md#source-compatibility-with-laravel)
for details and the publishing workaround.

## Custom Controller

Override the default locale-switching controller in `config/lingua.php`:

```php
'controller' => \App\Http\Controllers\LocaleController::class,
```

See the [operational guide](./docs/operations.md) for an example custom
controller.

## Upgrading from a previous version

Earlier versions of Lingua installed `@tooinfinity/lingua-react` unconditionally
as part of `php artisan lingua:install`. If your existing application relies on
that behavior, run the install command with the React adapter explicitly:

```bash
php artisan lingua:install --adapter=react
```

This preserves the previous React installation workflow while keeping the core
package free of frontend dependencies.

## License

MIT License. See [LICENSE.md](LICENSE.md).
