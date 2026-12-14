<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Supported Locales
    |--------------------------------------------------------------------------
    |
    | An array of locale codes that your application supports.
    |
    */
    'locales' => ['en'],

    /*
    |--------------------------------------------------------------------------
    | Default Locale
    |--------------------------------------------------------------------------
    |
    | The default locale to use when no locale can be resolved. It must be
    | included in the supported locales list above. Set to null to use
    | config('app.locale'), which must also be supported.
    |
    */
    'default' => null,

    /*
    |--------------------------------------------------------------------------
    | Fallback Locale Chains
    |--------------------------------------------------------------------------
    |
    | Configure ordered fallback locales for a requested locale. When a
    | translation key is missing in the requested locale, Lingua tries each
    | configured fallback locale in order before reaching the default locale.
    | Keys are matched and returned from the first locale in the chain that
    | defines them.
    |
    | Locale codes are normalized the same way as `lingua.locales` (for example,
    | 'fr-CA' becomes 'fr_CA'), so you may write either spelling in keys and
    | values. Only the requested locale's own chain is consulted; fallback
    | locales are not recursively expanded. Chains are de-duplicated while
    | preserving order, so circular chains cannot cause unbounded resolution.
    |
    | Example:
    |
    | 'fallbacks' => [
    |     'fr_CA' => ['fr', 'en'],
    |     'pt_BR' => ['pt', 'en'],
    | ],
    |
    | When no chain is configured for a locale, only the default locale is used
    | as the fallback, preserving the existing behavior.
    |
    */
    'fallbacks' => [],

    /*
    |--------------------------------------------------------------------------
    | Resolver Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for each locale resolver.
    |
    */
    'resolvers' => [
        'session' => [
            'key' => 'lingua.locale', // Session key to store the locale
        ],

        'cookie' => [
            'key' => 'lingua_locale',  // Cookie name
            'persist_on_set' => false, // Set cookie when Lingua::setLocale() is called
            'ttl_minutes' => 60 * 24 * 30, // Cookie lifetime in minutes (30 days)
        ],

        'accept_language' => [
            'enabled' => false, // Resolve locale from the HTTP Accept-Language request header
        ],

        'custom' => [], // Custom LocaleResolverInterface class names, tried after built-in resolvers
    ],

    /*
    |--------------------------------------------------------------------------
    | Route Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for the package's locale switching routes.
    |
    */
    'routes' => [
        'enabled' => true,  // Set it false to disable package routes
        'prefix' => '',     // Route prefix (e.g., 'api' or 'admin')
        'middleware' => ['web'],  // Middleware to apply to routes
    ],

    /*
    |--------------------------------------------------------------------------
    | Middleware Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for automatic middleware registration.
    |
    */
    'middleware' => [
        'auto_register' => true,  // Automatically register middleware to the specified group
        'group' => 'web',         // Middleware group to append to (e.g., 'web', 'api')
    ],

    /*
    |--------------------------------------------------------------------------
    | Controller Override
    |--------------------------------------------------------------------------
    |
    | Override the default locale switching controller with your own.
    | Set to null to use the default package controller.
    |
    */
    'controller' => null,

    /*
    |--------------------------------------------------------------------------
    | Translation Driver
    |--------------------------------------------------------------------------
    |
    | The driver to use for loading translations. Supported drivers: 'php', 'json'.
    | - 'php': Loads translations from PHP files in lang/{locale}/*.php
    | - 'json': Loads translations from JSON file at lang/{locale}.json
    |
    */
    'translation_driver' => 'php',

    /*
    |--------------------------------------------------------------------------
    | Frontend Translation Groups
    |--------------------------------------------------------------------------
    |
    | PHP translation groups to omit from the translations shared by the
    | middleware. These groups remain available to server-side Lingua APIs.
    | JSON translations have no group concept, so this option does not affect
    | the JSON driver.
    |
    */
    'excluded_groups' => [],

    /*
    |--------------------------------------------------------------------------
    | TypeScript Definitions
    |--------------------------------------------------------------------------
    |
    | Default output path for `php artisan lingua:types`, relative to the
    | application root. The command writes type-safe translation definitions
    | from the reference (default) locale. Override it per run with --output.
    |
    */
    'types' => [
        'output' => 'resources/js/lingua-types.ts',
    ],

    /*
    |--------------------------------------------------------------------------
    | Missing Translation Diagnostics
    |--------------------------------------------------------------------------
    |
    | Opt-in diagnostics for translation keys that remain unresolved after
    | Laravel's normal lookup and fallback behavior. Disabled by default.
    |
    | - 'enabled': report unresolved keys from the `translator` service, which
    |   backs Laravel's `__()` helper. Reports never include interpolation
    |   values.
    | - 'log': false disables logging, true logs to the default channel, and a
    |   string logs to that channel name. Callbacks are registered at runtime
    |   with `Lingua::onMissingTranslation()`.
    |
    */
    'diagnostics' => [
        'enabled' => false,
        'log' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | RTL (Right-to-Left) Locales
    |--------------------------------------------------------------------------
    |
    | An array of locale codes that use right-to-left text direction.
    | These are checked using the base language code (e.g., 'ar' matches 'ar_SA').
    |
    | Common RTL languages:
    | - ar: Arabic
    | - he: Hebrew
    | - fa: Persian/Farsi
    | - ur: Urdu
    | - ps: Pashto
    | - sd: Sindhi
    | - ku: Kurdish (Sorani)
    | - ug: Uyghur
    | - yi: Yiddish
    | - prs: Dari
    | - dv: Dhivehi (Maldivian)
    |
    */
    'rtl_locales' => ['ar', 'he', 'fa', 'ur', 'ps', 'sd', 'ku', 'ug', 'yi', 'prs', 'dv'],

    /*
    |--------------------------------------------------------------------------
    | Locale Metadata
    |--------------------------------------------------------------------------
    |
    | Optional display metadata for supported locales, exposed through the
    | Inertia payload under `localeMetadata`. Metadata is limited to supported
    | locales; entries for other locales are ignored. Metadata does not
    | implicitly enable a locale — `lingua.locales` remains the source of truth.
    |
    | Each entry may define:
    | - display_name: label shown in locale selectors (defaults to the locale code)
    | - native_name: name in the locale's own script (defaults to the locale code)
    | - direction: 'ltr' or 'rtl' (defaults to the direction derived from
    |   `lingua.rtl_locales`, matching the payload's `direction` and `isRtl`)
    |
    | Example:
    |
    | 'locale_metadata' => [
    |     'en' => [
    |         'display_name' => 'English',
    |         'native_name' => 'English',
    |         'direction' => 'ltr',
    |     ],
    |     'ar' => [
    |         'display_name' => 'Arabic',
    |         'native_name' => 'العربية',
    |         'direction' => 'rtl',
    |     ],
    | ],
    |
    | Locale keys may be written with hyphens (en-US); they are normalized like
    | `lingua.locales`.
    |
    */
    'locale_metadata' => [],

];
