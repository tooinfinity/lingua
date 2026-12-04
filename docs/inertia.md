# Inertia Integration and Frontend Contract

This guide documents the shared Inertia page-prop contract between the Laravel
Lingua package and frontend adapters. Framework-specific hooks and components
belong to their respective adapters (for example `@tooinfinity/lingua-react`),
not to this core documentation.

## Architecture

The `LinguaMiddleware` owns locale resolution and shares a single,
framework-neutral payload under the `lingua` key of every Inertia page. This
payload is the public boundary between the PHP package and any frontend adapter.
It contains no React- or Vue-specific assumptions, so the same payload can be
consumed by a Vue or other adapter without changing the PHP package.

## Page-prop payload

The middleware shares the payload lazily via `Inertia::share('lingua', ...)`:

```json
{
  "locale": "en",
  "locales": ["en", "fr", "es"],
  "translations": {
    "messages": {
      "welcome": "Welcome!",
      "greeting": "Hello, :name!"
    },
    "validation": {
      "required": "Required"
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
| `translations` | `object` | Translation groups keyed by group name (PHP driver) or a translation map (JSON driver) |
| `direction` | `'ltr' \| 'rtl'` | Text direction for the current locale |
| `isRtl` | `boolean` | Whether the current locale is right-to-left |

The `translations` shape depends on the configured `translation_driver`:

- `php` (default): groups keyed by file name — `{ "messages": { ... }, "validation": { ... } }`.
- `json`: a key-value map; nested JSON objects become associative arrays in PHP — `{ "Welcome!": "Welcome!", "auth": { "login": "Login" } }`.

## Consuming the payload

Frontend adapters read the payload through Inertia's shared page props. The PHP
package does not depend on any frontend framework.

For React, the `@tooinfinity/lingua-react` adapter exposes this payload through
`useTranslations()`:

```tsx
import { useTranslations } from '@tooinfinity/lingua-react';

function Welcome() {
    const { __, locale, locales, direction, isRtl } = useTranslations();

    return (
        <div dir={direction}>
            <h1>{__('messages.welcome')}</h1>
            <p>Current: {locale}</p>
        </div>
    );
}
```

See the [React adapter documentation](https://github.com/tooinfinity/lingua-react#readme) for the complete
framework-specific API reference (`__`, `locale`, `locales`, `direction`,
`isRtl`, TypeScript types, and usage examples). Core documentation deliberately
does not duplicate React-specific hooks or components.

## Locale switching

The package registers a `POST /locale` route (name `lingua.locale.update`)
unless `config('lingua.routes.enabled')` is `false`. The route validates the
requested locale against the supported locales, persists it to the session (and
cookie when `persist_on_set` is enabled), and redirects back.

With the default empty prefix, the endpoint is `POST /locale`. Configure a
prefix in `config/lingua.php`:

```php
'routes' => [
    'prefix' => 'api', // POST /api/locale
],
```

A React example (adapter-side, not part of the core contract):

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

The route URL must respect any configured `routes.prefix` (for example
`/api/locale`). The route name is always `lingua.locale.update`.

## Middleware groups and lazy loading

Apply the `lingua` middleware to routes that need translations. Without group
parameters, all translations are shared:

```php
Route::middleware(['web', 'lingua'])->get('/dashboard', function () {
    // All translations shared.
});
```

With group parameters, only the named groups are loaded (lazy loading):

```php
Route::middleware(['web', 'lingua:dashboard,common'])->get('/dashboard', function () {
    // Only 'dashboard' and 'common' translations shared.
});
```

The middleware always shares `locale`, `locales`, `direction`, and `isRtl`
regardless of which groups are loaded. See the
[translation sources guide](./translations.md#middleware-driven-lazy-loading).
