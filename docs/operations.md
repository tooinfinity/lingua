# Operational Guidance

This guide covers troubleshooting, security expectations, and upgrade/migration
notes for Laravel Lingua.

## Troubleshooting

### Installation

| Symptom | Likely cause | Fix |
|---------|--------------|-----|
| `config/lingua.php` not created | Installer did not publish config | Run `php artisan lingua:install` (publishes tag `lingua-config`). |
| `lingua:install` command not found | Package not installed or autoloader stale | Run `composer require tooinfinity/lingua` then `composer dump-autoload`. |
| `--adapter=react` fails | Unsupported adapter value or package manager missing | Only `react` is supported. Ensure npm/yarn/pnpm/bun is available. |

### Routes

| Symptom | Likely cause | Fix |
|---------|--------------|-----|
| `lingua.locale.update` route missing | `routes.enabled` is `false` | Set `config('lingua.routes.enabled')` to `true`. |
| 405 Method Not Allowed on `/locale` | Route only accepts `POST` | Use `POST` (the route does not accept `GET`). |
| Invalid locale rejected | Locale not in `config('lingua.locales')` | Add the locale to `locales`, or request a supported one. |

### Locale

| Symptom | Likely cause | Fix |
|---------|--------------|-----|
| Locale does not persist across requests | Cookie persistence disabled | Set `resolvers.cookie.persist_on_set` to `true`. |
| Cookie locale not selected | The request Lingua resolved has no incoming locale cookie; omitting the argument uses Laravel's container-bound request. | In HTTP, ensure the cookie is present on the active request or pass a `Request` explicitly. Outside HTTP, no browser cookie is available; use session/config or another resolver. Cookie reading is independent of `resolvers.cookie.persist_on_set` (which controls writing). |
| `en-us` not matched | Normalization differences | Locales are normalized (`en-us` → `en_US`); ensure `locales` uses the same canonical form. |

### Translation loading

| Symptom | Likely cause | Fix |
|---------|--------------|-----|
| Translations empty | Wrong `translation_driver` | Set `translation_driver` to `php` for `lang/{locale}/*.php` or `json` for `lang/{locale}.json`. |
| `translationGroup()` returns `[]` under JSON driver | JSON has no group concept | Use `translations()` for the translation map, or switch to the PHP driver. |
| `MalformedTranslationFileException` | Syntax error in `lang/{locale}.json` | Validate the JSON file; the exception message identifies the problem. |
| Group not found | Missing or misspelled group file | Create `lang/{locale}/{group}.php` and verify the name spelling. |
| Unresolved keys are not reported | Diagnostics are disabled | Set `diagnostics.enabled` to `true` in `config/lingua.php`. The translator hook registers during provider boot, so restart long-running workers after a change. |
| Unresolved keys are reported but not logged | `diagnostics.log` is `false` | Set `diagnostics.log` to `true` or to a channel name. |

### Translation catalog validation

The `lingua:check` Artisan command validates translation catalogs across all
configured locales by comparing each locale against the reference (default)
locale. It helps catch translation drift before deployment and is straightforward
to run in CI.

```bash
# Validate every supported locale against the reference locale
php artisan lingua:check

# Machine-readable output for CI
php artisan lingua:check --format=json

# Validate only a single locale
php artisan lingua:check --locale=fr
```

The command detects:

- Keys missing from a locale compared with the reference locale.
- Extra keys that are not present in the reference locale.
- Incompatible value types for matching keys.
- Mismatches in named interpolation placeholders (for example, `:name`).

It supports both the PHP and JSON translation drivers, respects `locales`,
`default`, `excluded_groups`, and `translation_driver` from `config/lingua.php`,
and uses the same catalog/key interpretation rules as runtime translation lookup
(including literal dotted keys for the JSON driver). Catalogs are compared
without the default-locale fallback so that missing keys can actually be detected.

The command returns a non-zero exit code when validation finds errors. Use
`--format=json` for machine-readable output suitable for CI.

### Translation catalog import and export

The `lingua:export` and `lingua:import` Artisan commands exchange translation
catalogs with external tools using a stable CSV interchange format. The CSV
columns are `locale,group,key,value`, where `group` is the PHP translation
group (empty for the JSON driver) and `key` is the flattened, dotted key path.

```bash
# Export every supported locale to standard output
php artisan lingua:export

# Export to a file
php artisan lingua:export --output=catalog.csv

# Export only one locale
php artisan lingua:export --locale=fr

# Export only selected groups (PHP driver only)
php artisan lingua:export --groups=messages,values
```

```bash
# Import a CSV file (existing values are never changed unless --overwrite is given)
php artisan lingua:import catalog.csv

# Report intended changes without writing any files
php artisan lingua:import catalog.csv --dry-run

# Apply changes, overwriting existing translated values
php artisan lingua:import catalog.csv --overwrite
```

Import validates every row before applying anything. Unsupported locales,
missing keys, invalid group names, duplicate `locale/group/key` entries within
the file, and rows that would change an existing value without `--overwrite`
are reported as errors. Existing catalog files remain unchanged unless an
import is explicitly applied.

## Security

### Translation-group names

Group names are validated before they are used to build a file path:

- Empty names are rejected.
- Path separators (`/`, `\`) and null bytes are rejected.
- `.` and `..` are rejected.
- Names must match `^[a-zA-Z0-9_.-]+$`.

The resolved path is additionally checked with `realpath()` to confirm it stays
inside the intended locale translation directory, blocking path traversal and
symlink escape. Invalid names throw
`TooInfinity\Lingua\Exceptions\InvalidTranslationGroupException`.

**Do not pass unsanitized user input directly as a translation-group name.**
Validate it against the same convention before passing it to
`Lingua::translationGroup()`, `Lingua::translationsFor()`, or as a
`lingua` middleware parameter.

### Translation files

PHP group files must return an array; non-array files are skipped. JSON files
must contain an object of key-value pairs; arrays and non-object payloads throw
`MalformedTranslationFileException`. Missing files yield empty translation sets
rather than errors.

By default, middleware shares every PHP translation group with the frontend.
Configure `excluded_groups` in `config/lingua.php` to prevent server-only groups
from being included in eager or lazy middleware payloads:

```php
'excluded_groups' => ['internal', 'admin'],
```

This protects middleware-shared payloads only; server-side Lingua APIs can still
load those groups. JSON translations are a flat map, not groups, so this option
does not filter JSON payloads. See [translation loading](./translations.md#middleware-driven-lazy-loading)
for details.

### Locale switching

The `POST /locale` route validates the requested locale against the configured
supported locales (`Rule::in($lingua->supportedLocales())`). Only supported
locales can be activated through the endpoint.

## Upgrade and migration notes

### 0.3.0 — Laravel 11 support dropped

Laravel 11 support was dropped to make room for Laravel 13 and Inertia 3. If you
are still on Laravel 11, pin `tooinfinity/lingua` to `^0.2.0`.

### Decoupling of the React adapter

Earlier versions installed `@tooinfinity/lingua-react` unconditionally as part of
`php artisan lingua:install`. The React adapter is now installed explicitly:

```bash
php artisan lingua:install --adapter=react
```

The core package itself is frontend-agnostic and has no React dependency.

### Configuration keys

All configuration lives in `config/lingua.php` after running
`php artisan lingua:install`. Review the published file for the current defaults;
defaults are documented inline in the file and summarized in the
[installation guide](./installation.md#publish-and-edit-configuration).

There are no planned or unsupported features documented as available in these
guides. If a behavior or compatibility requirement changes, update this guide
alongside the code.
