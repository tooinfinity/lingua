# Inertia Integration and Frontend Contract

This guide documents the shared Inertia page-prop contract between the Laravel
Lingua package and frontend adapters. Framework-specific hooks and components
belong to their respective adapters (for example `@tooinfinity/lingua-react`),
not to this core documentation.

## Architecture

`Lingua::payload()` composes the public, frontend-framework-neutral payload.
`LinguaMiddleware` shares that same value under the `lingua` key of Inertia pages,
so Inertia adapters do not need to reimplement the contract. Applications using
Blade, Livewire, an API, or another frontend can retrieve it directly:

```php
$payload = app(\TooInfinity\Lingua\Lingua::class)->payload();
// Or use the facade: \TooInfinity\Lingua\Facades\Lingua::payload();
```

This package is a Laravel package, not a framework-independent PHP library, and
`inertiajs/inertia-laravel` remains a runtime dependency. The payload API itself
does not require an application to use the Inertia middleware or a frontend
adapter.

## Page-prop payload

The middleware shares the payload lazily via `Inertia::share('lingua', ...)`. It
uses Laravel's active locale when Inertia evaluates the shared props, so locale
changes made later in the request are reflected consistently in metadata and
translations. Direct calls to `payload()` resolve Lingua's configured locale
unless an explicit locale is supplied:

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
  "isRtl": false,
  "localeMetadata": {
    "en": {
      "displayName": "English",
      "nativeName": "English",
      "direction": "ltr"
    },
    "fr": {
      "displayName": "French",
      "nativeName": "français",
      "direction": "ltr"
    },
    "es": {
      "displayName": "Spanish",
      "nativeName": "español",
      "direction": "ltr"
    }
  }
}
```

| Property | Type | Description |
|----------|------|-------------|
| `locale` | `string` | The currently resolved locale |
| `locales` | `string[]` | All configured supported locales |
| `translations` | recursive JSON-compatible values | Translation groups keyed by group name (PHP driver) or a translation map (JSON driver); nested maps, lists, and scalar leaves are preserved |
| `direction` | `'ltr' \| 'rtl'` | Text direction for the current locale |
| `isRtl` | `boolean` | Whether the current locale is right-to-left |
| `localeMetadata` | `object` | Display metadata keyed by locale code, limited to supported locales. Each value has `displayName`, `nativeName`, and `direction`; omitted fields fall back to documented defaults in `config/lingua.php` |
| `localeSwitchEndpoint` | `string` (optional) | Registered locale-switch route URL, including any configured prefix; included when the route exists |

The `translations` shape depends on the configured `translation_driver`:

- `php` (default): groups keyed by file name — `{ "messages": { ... }, "validation": { ... } }`.
- `json`: a key-value map; nested JSON objects become associative arrays in PHP, JSON arrays remain indexed arrays, and scalar leaves are preserved — `{ "Welcome!": "Welcome!", "auth": { "login": "Login" }, "items": ["one", "two"], "count": 2 }`.

Pass PHP group names to limit the payload, or an empty list to omit translations:

```php
$payload = app(\TooInfinity\Lingua\Lingua::class)->payload(['dashboard', 'common']);
$empty = app(\TooInfinity\Lingua\Lingua::class)->payload([]);
```

Omitting the argument includes all translations. `lingua.excluded_groups` is
applied to PHP payloads only; those groups remain available through the
server-side translation APIs. JSON translations are ungrouped, so group-limited
loading is not applicable to that driver.

Translation values form a recursive JSON-compatible tree: maps, lists, and
string, number, boolean, or `null` leaves. Frontend adapters may expose their
own lookup semantics; the React adapter's `__()` helper returns string leaves
only and returns the key for a non-string terminal value. Read the raw
`translations` prop to consume lists or scalar values.

Plural entries are part of that tree: a map of CLDR plural categories to
messages travels unchanged through both drivers, so adapters receive the same
definition. The React adapter selects the category with `Intl.PluralRules` and
exposes it as `choice()` from `useTranslations()`. See the
[translation sources guide](./translations.md#pluralization) for the catalog
shape and selection rules.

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

See the [React adapter documentation](../packages/lingua-react/README.md) for the complete
framework-specific API reference (`__`, `locale`, `locales`, `direction`,
`isRtl`, TypeScript types, and usage examples). Core documentation deliberately
does not duplicate React-specific hooks or components.

## Rendering a locale switcher

The `localeMetadata` payload exposes display metadata for every supported
locale, so a locale switcher can render native labels without the application
maintaining its own locale configuration:

```php
$payload = app(\TooInfinity\Lingua\Lingua::class)->payload();

// Example switcher markup, driven by the shared payload:
//
// <ul>
//   {foreach $payload['localeMetadata'] as $code => $meta}
//     <li>
//       <button
//         :disabled="{$code === $payload['locale']}"
//         dir="{$meta['direction']}"
//       >
//         {$meta['displayName'] ?? $code}
//       </button>
//     </li>
//   {/endforeach}
// </ul>
```

Each metadata value has `displayName`, `nativeName`, and `direction`. Fields
omitted from `config('lingua.locale_metadata')` fall back to documented
defaults, so every supported locale always has a usable label and a direction
consistent with the payload's `direction` and `isRtl` fields.

Metadata is scoped to supported locales: entries for unsupported locales are
never exposed, and configuring metadata does not implicitly enable a locale —
`lingua.locales` remains the source of truth.

## Locale switching

The package registers a `POST /locale` route (name `lingua.locale.update`)
unless `config('lingua.routes.enabled')` is `false`. The route validates the
requested locale against the supported locales, persists it to the session (and
cookie when `persist_on_set` is enabled), and redirects back.

With the default empty prefix, the endpoint is `POST /locale`. The payload
includes the registered route URL as `localeSwitchEndpoint`, so it reflects any
configured prefix. If the route is disabled or otherwise unavailable, this
optional field is omitted. Configure a prefix in `config/lingua.php`:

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

The route name is always `lingua.locale.update`. The React adapter falls back
to `/locale` for older payloads that do not include `localeSwitchEndpoint`.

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
