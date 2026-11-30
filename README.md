# Lingua

[![Tests](https://github.com/tooinfinity/lingua/actions/workflows/tests.yml/badge.svg)](https://github.com/tooinfinity/lingua/actions/workflows/tests.yml)
[![PHP Version](https://img.shields.io/packagist/php-v/tooinfinity/lingua)](https://packagist.org/packages/tooinfinity/lingua)
[![Laravel Version](https://img.shields.io/badge/Laravel-12.x%20%7C%2013.x-red.svg)](https://laravel.com)
[![Latest Stable Version](https://img.shields.io/packagist/v/tooinfinity/lingua)](https://packagist.org/packages/tooinfinity/lingua)
[![License](https://img.shields.io/packagist/l/tooinfinity/lingua)](LICENSE.md)

> ⚠️ **Under Development**: This package is currently under active development and is not ready for production use.

Share Laravel translations with your Inertia.js + React frontend.

## Supported Versions

| Package | Supported versions |
|---------|--------------------|
| Laravel | 12.x, 13.x |
| Inertia.js (Laravel adapter) | 2.x, 3.x |
| PHP | 8.4+ |

Laravel 11 support was dropped in the 0.3.0 release to make room for Laravel 13 and Inertia 3. If you are still on Laravel 11, pin `tooinfinity/lingua` to `^0.2.0`.

## Quick Start

### 1. Install the Laravel package

```bash
composer require tooinfinity/lingua
php artisan lingua:install
```

This installs the Laravel package and publishes its configuration. It does **not** install a frontend framework.

### 2. Install a frontend adapter (optional)

Lingua is frontend-agnostic. Choose an adapter that matches your frontend stack and install it explicitly:

```bash
# React (Inertia.js)
php artisan lingua:install --adapter=react
```

This installs `@tooinfinity/lingua-react` using your detected package manager (npm, yarn, pnpm, or bun).

If your application does not use a frontend adapter, skip this step — the core package works on its own.

### 2. Configure Locales

Edit `config/lingua.php`:

```php
'locales' => ['en', 'fr', 'es'],
```

### 3. Middleware

**The middleware is auto-registered to the `web` group by default.** No action needed for most apps.

To disable auto-registration and add manually:

```php
// config/lingua.php
'middleware' => [
    'auto_register' => false,
],

// bootstrap/app.php
->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [
        \TooInfinity\Lingua\Http\Middleware\LinguaMiddleware::class,
    ]);
})
```

### 4. Create Translations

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

### 5. Use in React

```tsx
import { useTranslations } from '@tooinfinity/lingua-react';

function Welcome() {
    const { __, locale, locales } = useTranslations();

    return (
        <div>
            <h1>{__('messages.welcome')}</h1>
            <p>{__('messages.greeting', { name: 'John' })}</p>
            <p>Current: {locale}</p>
        </div>
    );
}
```

## Frontend Adapters

The `lingua` core package owns locale resolution, translation loading, and the shared Inertia payload contract. It is intentionally framework-neutral, so installing it never requires React or any other frontend framework.

Framework-specific behavior lives in separate adapters:

| Adapter | Package | Install command |
|---------|---------|-----------------|
| React (Inertia.js) | `@tooinfinity/lingua-react` | `php artisan lingua:install --adapter=react` |

To use a React frontend:

1. Install the adapter: `php artisan lingua:install --adapter=react`
2. Import and use the hook from `@tooinfinity/lingua-react` (see "Use in React" above).

The Inertia page-prop contract shared by `LinguaMiddleware` contains no React- or Vue-specific assumptions, so the same payload can be consumed by any future adapter without changing the PHP package.

### Upgrading from a previous version

Earlier versions of Lingua installed `@tooinfinity/lingua-react` unconditionally as part of `php artisan lingua:install`. If your existing application relies on that behavior, run the install command with the React adapter explicitly:

```bash
php artisan lingua:install --adapter=react
```

This preserves the previous React installation workflow while keeping the core package free of frontend dependencies.

## Locale Switching

```tsx
import { router } from '@inertiajs/react';
import { useTranslations } from '@tooinfinity/lingua-react';

function LocaleSwitcher() {
    const { locale, locales } = useTranslations();

    const switchLocale = (newLocale: string) => {
        router.post('/locale', { locale: newLocale });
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

Load only the translations needed for a specific request by passing group names to the middleware.
When no groups are provided, Lingua shares all translations.

```php
Route::middleware(['web', 'lingua:common,validation'])->get('/dashboard', function () {
    // ...
});
```

You can also load specific groups manually via `Lingua::translationsFor(['common', 'validation'])`.

## API Reference

### `useTranslations()` Hook

```tsx
const { __, locale, locales, direction, isRtl } = useTranslations();

__('messages.welcome')                    // "Welcome!"
__('messages.greeting', { name: 'John' }) // "Hello, John!"
```

| Property | Type | Description |
|----------|------|-------------|
| `__` | `function` | Translation function |
| `locale` | `string` | Current locale |
| `locales` | `string[]` | Supported locales |
| `direction` | `'ltr' \| 'rtl'` | Text direction |
| `isRtl` | `boolean` | Is RTL locale |

### Facade

```php
use TooInfinity\Lingua\Facades\Lingua;

Lingua::getLocale();           // Get current locale
Lingua::setLocale('fr');       // Set locale (optionally persists cookie)
Lingua::supportedLocales();    // Get supported locales
Lingua::translations();        // Get all translations (missing keys fall back to default locale)
```

### Fallback Locale Behavior

When a translation key is missing in the current locale, Lingua automatically fills it from the default locale.
This applies to:
- PHP translation groups loaded via `Lingua::translationGroup()` and `Lingua::translations()`
- JSON translations loaded via `Lingua::translations()` when `translation_driver` is `json`

If the current locale already matches the default locale, no fallback merge occurs.

```php
// config/lingua.php
'default' => 'en',
```

```php
// lang/en/auth.php
return [
    'login' => 'Login',
    'logout' => 'Logout',
];

// lang/fr/auth.php
return [
    'login' => 'Connexion',
];

Lingua::setLocale('fr');

// 'logout' comes from the default locale
Lingua::translationGroup('auth');
// ['login' => 'Connexion', 'logout' => 'Logout']
```

### Routes

| Method | URI | Description |
|--------|-----|-------------|
| POST | `/locale` | Switch locale |

> **Note:** The route prefix can be configured via `config('lingua.routes.prefix')`.

## Inertia Page-Prop Contract

The `LinguaMiddleware` shares a single, framework-neutral payload under the `lingua` key of every Inertia page. This contract is the public boundary between the PHP package and any frontend adapter (React, Vue, or future adapters). It contains no React- or Vue-specific assumptions.

The middleware shares the payload lazily via `Inertia::share('lingua', fn () => [...])`:

```json
{
  "locale": "en",
  "locales": ["en", "fr", "es"],
  "translations": {
    "messages": {
      "welcome": "Welcome!",
      "greeting": "Hello, :name!"
    }
  },
  "direction": "ltr",
  "isRtl": false
}
```

| Property | Type | Description |
|----------|------|-------------|
| `locale` | `string` | The currently resolved locale |
| `locales` | `string[]` | All configured supported locales |
| `translations` | `object` | Translation groups keyed by group name (PHP driver) or a flat key map (JSON driver) |
| `direction` | `'ltr' \| 'rtl'` | Text direction for the current locale |
| `isRtl` | `boolean` | Whether the current locale is right-to-left |

Frontend adapters consume this payload through Inertia's page props (e.g. `usePage<{ lingua?: LinguaProps }>()` in React). The PHP package does not depend on any frontend framework, so the same payload can be consumed by a Vue or other adapter without change.

## Translation File Formats

Lingua supports both PHP and JSON translation files. Configure the driver in `config/lingua.php`:

```php
'translation_driver' => 'php', // or 'json'
```

### PHP Translations (Default)

PHP translations are organized in groups (files) under `lang/{locale}/`:

```
lang/
├── en/
│   ├── messages.php
│   └── validation.php
└── fr/
    ├── messages.php
    └── validation.php
```

```php
// lang/en/messages.php
return [
    'welcome' => 'Welcome!',
    'greeting' => 'Hello, :name!',
];
```

**Shared to React as:**

```json
{
  "messages": {
    "welcome": "Welcome!",
    "greeting": "Hello, :name!"
  },
  "validation": { ... }
}
```

Access in React: `__('messages.welcome')`

### JSON Translations

JSON translations use a flat key-value structure in `lang/{locale}.json`:

```
lang/
├── en.json
└── fr.json
```

```json
// lang/en.json
{
  "Welcome!": "Welcome!",
  "Hello, :name!": "Hello, :name!",
  "auth.login": "Login",
  "auth.logout": "Logout"
}
```

**Shared to React as-is (flat structure):**

```json
{
  "Welcome!": "Welcome!",
  "Hello, :name!": "Hello, :name!",
  "auth.login": "Login",
  "auth.logout": "Logout"
}
```

Access in React: `__('Welcome!')` or `__('auth.login')`

> **Tip:** JSON translations are ideal for simple apps or when using Laravel's `__()` helper with literal string keys.

## Advanced

### Custom Controller

```php
// config/lingua.php
'controller' => \App\Http\Controllers\LocaleController::class,
```

```php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use TooInfinity\Lingua\Lingua;

class LocaleController
{
    public function __invoke(Request $request, Lingua $lingua)
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in($lingua->supportedLocales())],
        ]);

        $lingua->setLocale($validated['locale']);

        return redirect()->route('dashboard');
    }
}
```

## License

MIT License. See [LICENSE.md](LICENSE.md).
