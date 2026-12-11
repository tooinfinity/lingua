# Translation Sources and Loading

This guide covers the translation file formats, the translation driver, eager
versus lazy loading, and the translation-group APIs.

## Architecture

The `TooInfinity\Lingua\Lingua` class owns translation loading and fallback
behavior. Frontend-specific consumption belongs to adapters
(for example `@tooinfinity/lingua-react`).

## Translation drivers

Configure the driver in `config/lingua.php`:

```php
'translation_driver' => 'php', // or 'json'
```

| Driver | Source | Shape | Default |
|--------|--------|-------|---------|
| `php` | `lang/{locale}/*.php` | Groups keyed by file name | Yes |
| `json` | `lang/{locale}.json` | Key-value map; nested objects become associative arrays, lists remain indexed arrays, and scalar values are preserved | No |

### Source compatibility with Laravel

Lingua reads translation files directly from the application's `lang` directory;
its payload is not a mirror of every source Laravel's `__()` helper can resolve.
The PHP driver reads only `lang/{locale}/*.php`, and the JSON driver reads only
`lang/{locale}.json`. Neither driver uses Laravel's registered translation
loader, so framework language files, additional registered paths, JSON paths,
and package namespaces are not automatically included. A translation can
therefore resolve through `__()` while being absent from the Lingua payload.

To include Laravel's built-in English translations, run `php artisan lang:publish`
and configure the locale as supported. This publishes files such as
`lang/en/validation.php`, which Lingua's PHP driver can then load. For other
locales or the JSON driver, provide the translations under Lingua's documented
application paths (`lang/{locale}/*.php` or `lang/{locale}.json`). Package or
custom-path translations must likewise be copied or adapted to those paths if
they need to be sent to the frontend.

### PHP translations (default)

PHP translations are organized in groups (files) under `lang/{locale}/`. The
locale path must use the canonical spelling returned by
`Lingua::supportedLocales()` (for example, `zh_Hant_TW`):

```
lang/
├── en/
│   ├── messages.php
│   └── validation.php
├── fr/
│   ├── messages.php
│   └── validation.php
└── zh_Hant_TW/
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

Each group file must return an array. Non-array files are skipped. Nested
arrays can represent maps or lists, and JSON-compatible scalar leaves (strings,
numbers, booleans, and `null`) are preserved in the payload.

### JSON translations

JSON translations use a top-level object in `lang/{locale}.json`. Nested JSON
objects become associative arrays in PHP, arrays remain indexed lists, and
string, number, boolean, and `null` leaves are preserved:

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
  "auth": {
    "login": "Login"
  },
  "items": ["one", "two"],
  "metadata": {
    "count": 2,
    "enabled": true,
    "optional": null
  }
}
```

A missing JSON file yields an empty translation set. A malformed JSON file, a
non-object payload, or a JSON array throws
`TooInfinity\Lingua\Exceptions\MalformedTranslationFileException`.

> JSON translations are ideal for simple apps or when using Laravel's `__()`
> helper with literal string keys. They do not support translation groups.

## Eager versus lazy loading

| Method | Behavior | Use when |
|--------|----------|----------|
| `Lingua::translations()` | Loads **all** groups (PHP driver) or the whole JSON file. | You need every translation on the page (default middleware behavior). |
| `Lingua::translationGroup(string $group)` | Loads a single group. | You need one specific group. |
| `Lingua::translationsFor(array $groups)` | Loads several named groups. | You need a subset of groups. |

With the JSON driver, groups are not applicable: `translationGroup()` and
`translationsFor()` return `[]` because JSON translations are stored in a single
flat file. This keeps eager and lazy access consistent with the configured
driver — PHP files are never read implicitly under the JSON driver.

### Eager loading (all translations)

```php
$translations = $lingua->translations();
// [
//   'messages' => ['welcome' => 'Welcome!', 'greeting' => 'Hello, :name!'],
//   'validation' => ['required' => 'Required'],
// ]
```

### Lazy loading (specific groups)

```php
$translations = $lingua->translationsFor(['common', 'validation']);
// ['common' => [...], 'validation' => [...]]

$auth = $lingua->translationGroup('auth');
// ['login' => 'Login', 'logout' => 'Logout']
```

Requesting a non-existent PHP group returns `[]`. Invalid group names (path
traversal, separators, null bytes, `.`, `..`, or characters outside
`^[a-zA-Z0-9_.-]+$`) throw
`TooInfinity\Lingua\Exceptions\InvalidTranslationGroupException`.

## Middleware-driven lazy loading

When the `lingua` middleware is applied with group parameters, only those groups
are loaded for that route:

```php
Route::middleware(['web', 'lingua:dashboard,common'])->get('/dashboard', function () {
    // Only the 'dashboard' and 'common' groups are shared.
});
```

Without group parameters, all translations are shared:

```php
Route::middleware(['web', 'lingua'])->get('/dashboard', function () {
    // All groups are shared unless excluded_groups is configured.
});
```

Use `excluded_groups` in `config/lingua.php` to keep server-only PHP groups out
of middleware-shared payloads:

```php
'excluded_groups' => ['internal', 'admin'],
```

Excluded groups are omitted from eager sharing and are ignored when explicitly
listed as lazy middleware parameters. This setting affects only middleware
sharing; `Lingua::translations()`, `translationGroup()`, and `translationsFor()`
remain available to server-side code. JSON translations have no group concept,
so `excluded_groups` does not filter the JSON map. The middleware always shares
`locale`, `locales`, `direction`, and `isRtl`, regardless of which translation
groups are loaded. See the [Inertia integration guide](./inertia.md).

## Missing keys and fallback lookup

Missing keys are filled from the default locale (see
[Locale resolution and fallback](./locale-resolution.md#fallback-translations)).
When the current locale matches the default locale, no fallback merge occurs.

### PHP driver fallback

Fallback is applied per group by recursively merging keyed maps. Missing keys
from the default locale are preserved while current-locale values take
precedence. An explicit empty PHP array at a keyed-map position clears that
fallback map; an empty group file clears the group. List-valued entries are
replaced as a whole, not merged by numeric index; this applies to nested lists
too, and an explicit empty list replaces the fallback list.

### JSON driver fallback

Fallback is applied recursively, so current-locale values take precedence and
missing nested keys come from the default locale. An explicit empty JSON object
(`{}`) clears the corresponding fallback map, including when it is the entire
current-locale file. JSON arrays retain their existing recursive, index-based
merge behavior, so shorter or empty arrays do not remove trailing fallback
items.

## Pluralization

Lingua selects plural forms with the active locale's plural rules. The same
catalog shape works with both drivers, and the PHP package and the React adapter
turn one definition into the same string.

| Surface | API |
|---------|-----|
| PHP | `Lingua::choice($key, $count, $replace = [], $locale = null)` |
| React | `choice(key, count, replacements?)` from `useTranslations()` |

### Canonical catalog form

A plural entry is a map of CLDR plural category names to message strings. The
category names are `zero`, `one`, `two`, `few`, `many`, and `other`:

```php
// lang/en/messages.php
return [
    'apples' => [
        'one' => ':count apple',
        'other' => ':count apples',
    ],
];

// lang/ru/messages.php
return [
    'apples' => [
        'one' => ':count яблоко',
        'few' => ':count яблока',
        'many' => ':count яблок',
        'other' => ':count яблока',
    ],
];
```

The JSON driver uses the same nested map:

```json
// lang/en.json
{
  "messages": {
    "apples": { "one": ":count apple", "other": ":count apples" }
  }
}
```

A definition may omit categories. It must be a non-empty map of known category
names to strings; a list, a plain string, an unknown category name, or a
non-string form is invalid.

### Category selection

- PHP uses ICU plural rules through `ext-intl`, so the result matches CLDR.
Without `ext-intl` it can only use the English one/other rule, so enable the
extension to get locale-specific categories.
- The React adapter uses `Intl.PluralRules` with the payload locale.
- Both use the same category names, so with `ext-intl` enabled the same
definition and count produce the same string in PHP and React. The shared
fixture `tests/Fixtures/lingua-plural-contract.json` verifies this parity.

When the selected category is not defined, Lingua uses `other`. When `other` is
also missing, it uses the first defined category in canonical order (`zero`,
`one`, `two`, `few`, `many`, `other`). Plural entries fall back per category from
the default locale, so a locale can define only the categories it changes.

### Interpolation

`:count` is always available, and other replacement values follow the same
`:placeholder` rules as string translations, including the `:Name` and `:NAME`
forms. An explicit `count` replacement value takes precedence over the injected
count.

```php
Lingua::choice('messages.apples', 5);                    // "5 apples"
Lingua::choice('messages.items', 3, ['name' => 'Jane']); // "3 items for Jane"
```

### Missing and invalid entries

A missing key returns the key unchanged. A key whose value is not a valid plural
map throws
`TooInfinity\Lingua\Exceptions\InvalidPluralDefinitionException`, and the message
names the key, the locale, and the expected shape. The React adapter never
throws during render: a missing or invalid entry returns the key and is offered
to its opt-in diagnostics. Existing string lookup stays unchanged: `__()`,
`translations()`, and `translationGroup()` return the plural map as a nested
array, and `__()` in the adapter returns the key for a plural map.

## Missing translation diagnostics

Diagnostics for unresolved keys are opt-in and off by default. When enabled,
Lingua reports translation keys that stay unresolved after Laravel's normal
lookup and fallback behavior:

```php
// config/lingua.php
'diagnostics' => [
    'enabled' => true,
    'log' => false, // true = default channel, or a channel name
],
```

Lingua hooks Laravel's translator, so every `__()` call is covered, including
Blade views, controllers, and validation messages. A key resolved from the
current locale or from the fallback locale is never reported, and a missing key
still returns the requested key unchanged.

Register a callback at runtime when you need custom handling. The callback
receives the key, the requested locale, and the translation group when the key
has one:

```php
use TooInfinity\Lingua\Facades\Lingua;

Lingua::onMissingTranslation(function (string $key, string $locale, ?string $group): void {
    report_unresolved_translation($key, $locale, $group);
});
```

The group is the first segment of a dotted key (`messages.welcome` →
`messages`). Namespaced keys keep their namespace
(`vendor::messages.welcome` → `vendor::messages`), and flat JSON keys used as
lines have no group (`null`).

Lingua wraps a missing-key callback the application already registered with
Laravel's translator, so it keeps working: Lingua reports the key, then returns
that callback's result. Register the application callback before Lingua boots
(for example in a service provider listed earlier in `bootstrap/providers.php`).
A callback registered after Lingua boots replaces the diagnostics hook, so
reports stop; remove the later registration if you need both.

Reports are deduplicated per locale and key for the current request lifecycle,
so one request reports the same key once. A locale change reports the key again
for the new locale. Reports never include interpolation values.

Set `diagnostics.log` to `true` to write reports to the default log channel, or
to a channel name to use that channel. Each entry contains the key, locale, and
group. The React adapter keeps its own, independently configured diagnostics;
see the [React README](../packages/lingua-react/README.md#missing-translation-diagnostics).

## Available groups

`Lingua::availableGroups()` returns the sorted, deduplicated union of PHP group
file names in the current locale and, when different, the default locale. This
matches the groups resolvable via `translationGroup()` after default-locale
fallback:

```php
$lingua->availableGroups(); // ['auth', 'common', 'dashboard', 'validation']
```

It returns `[]` when neither locale has a translation directory containing
PHP group files.

## Security constraints for translation-group loading

Translation-group names are validated before they are used to build a file path:

- Empty names are rejected.
- Path separators (`/`, `\`) and null bytes are rejected.
- `.` and `..` are rejected.
- Names must match `^[a-zA-Z0-9_.-]+$`.

In addition, the resolved file path is checked with `realpath()` to ensure it
stays inside the intended locale translation directory. Symlinks or traversal
attempts that resolve outside the directory are not loaded and return `[]` for
that group.

These constraints apply to `translationGroup()`, `translationsFor()`, and
middleware group parameters. They exist so untrusted group names (for example
from request input) cannot be used to read arbitrary files.

## Troubleshooting

| Symptom | Likely cause | Fix |
|---------|--------------|-----|
| Translations are empty | Wrong `translation_driver` for your file format | Match `translation_driver` to `php` (`.php` groups) or `json` (`.json` files). |
| `translationGroup()` returns `[]` under JSON driver | JSON has no group concept | Use `translations()` for the flat map, or switch to the PHP driver. |
| Group not found | Group file missing or mistyped | Create `lang/{locale}/{group}.php` or check the name spelling. |
| Malformed JSON error | Syntax error in `lang/{locale}.json` | Validate the JSON file; see the exception message for details. |
| Unexpected `..`/separator error | Group name contains invalid characters | Sanitize group names to `^[a-zA-Z0-9_.-]+$`. |
