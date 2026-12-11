# Installation and Configuration

This guide covers installing and configuring the Laravel Lingua package.
Framework-specific setup (for example, the React adapter) is covered in the
[Inertia integration guide](./inertia.md) and the
[React package README](../packages/lingua-react/README.md).

## Supported versions

| Component | Supported versions |
|-----------|--------------------|
| PHP | 8.4+ |
| Laravel | 12.x, 13.x |
| Inertia.js (Laravel adapter) | 2.x, 3.x |

Laravel 11 support was dropped in the 0.3.0 release. If you are still on Laravel 11,
pin `tooinfinity/lingua` to `^0.2.0`.

## 1. Install the package

```bash
composer require tooinfinity/lingua
php artisan lingua:install
```

The installer:

1. Publishes the package configuration to `config/lingua.php` (tag `lingua-config`).
2. Optionally installs a frontend adapter when `--adapter=react` is passed.

The service provider is auto-discovered through Laravel's package discovery
(`extra.laravel.providers` in `composer.json`), so no manual provider registration
is required.

### Install command options

| Option | Description |
|--------|-------------|
| `--adapter=react` | Install the `@tooinfinity/lingua-react` npm package using your detected package manager (bun, pnpm, yarn, or npm). |

The core installer never forces a frontend dependency. Omit `--adapter` (or pass
`--adapter=none`) to install only the PHP package.

```bash
# PHP package only
php artisan lingua:install

# PHP package + React adapter
php artisan lingua:install --adapter=react
```

Only `react` is a supported adapter value; any other value causes the command to
fail.

## 2. Publish and edit configuration

The installer publishes `config/lingua.php`. All options below are documented
inside that file with their defaults.

```php
return [
    'locales' => ['en'],
    'default' => null,
    'resolvers' => [
        'session' => ['key' => 'lingua.locale'],
        'cookie' => [
            'key' => 'lingua_locale',
            'persist_on_set' => false,
            'ttl_minutes' => 60 * 24 * 30,
        ],
    ],
    'routes' => [
        'enabled' => true,
        'prefix' => '',
        'middleware' => ['web'],
    ],
    'middleware' => [
        'auto_register' => true,
        'group' => 'web',
    ],
    'controller' => null,
    'translation_driver' => 'php',
    'diagnostics' => [
        'enabled' => false,
        'log' => false,
    ],
    'rtl_locales' => ['ar', 'he', 'fa', 'ur', 'ps', 'sd', 'ku', 'ug', 'yi', 'prs', 'dv'],
];
```

| Key | Default | Description |
|-----|---------|-------------|
| `locales` | `['en']` | Supported locale codes. Used to validate resolved and requested locales. |
| `default` | `null` | Default locale when none can be resolved. Must be included in `locales`; `null` uses the `app.locale` value captured at service-provider registration, which must also be supported. |
| `resolvers.session.key` | `'lingua.locale'` | Session key used to persist the chosen locale. |
| `resolvers.cookie.key` | `'lingua_locale'` | Cookie name used to persist the chosen locale. |
| `resolvers.cookie.persist_on_set` | `false` | Set a cookie whenever `Lingua::setLocale()` is called. |
| `resolvers.cookie.ttl_minutes` | `43200` (30 days) | Cookie lifetime in minutes. |
| `routes.enabled` | `true` | Register the package's locale-switching route. |
| `routes.prefix` | `''` | Route prefix (for example `'api'` or `'admin'`). |
| `routes.middleware` | `['web']` | Middleware applied to the package routes. |
| `middleware.auto_register` | `true` | Automatically append the `lingua` middleware to the configured group. |
| `middleware.group` | `'web'` | Middleware group the `lingua` middleware is appended to. |
| `controller` | `null` | Custom locale-switching controller class. `null` uses the package default. |
| `translation_driver` | `'php'` | Translation driver: `'php'` or `'json'`. |
| `diagnostics.enabled` | `false` | Report translation keys that stay unresolved after lookup and fallback. Reports are deduplicated per request and never include interpolation values. |
| `diagnostics.log` | `false` | Log unresolved keys: `false` disables logging, `true` uses the default channel, and a string selects that channel. Callbacks are registered with `Lingua::onMissingTranslation()`. |
| `rtl_locales` | `['ar', 'he', ...]` | Base language codes treated as right-to-left. |

## 3. Middleware

The `lingua` middleware alias is always registered. By default it is also
auto-appended to the `web` middleware group, so locale resolution runs on every
web request with no further configuration.

To disable auto-registration and add the middleware manually:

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

## 4. Create translations

PHP translations live in `lang/{locale}/`:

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

// lang/fr/messages.php
return [
    'welcome' => 'Bienvenue!',
    'greeting' => 'Bonjour, :name!',
];
```

JSON translations live in `lang/{locale}.json` and are selected by setting
`translation_driver` to `'json'`. See the [translation sources guide](./translations.md).

## Next steps

- [Locale resolution and fallback](./locale-resolution.md)
- [Translation sources and loading](./translations.md)
- [Inertia integration and frontend contract](./inertia.md)
- [Operational guidance](./operations.md)
