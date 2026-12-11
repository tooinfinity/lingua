# Type-safe Translation Definitions

Lingua can generate TypeScript definitions from your translation catalog. The
generated file gives the React adapter compile-time checks for translation keys
and interpolation placeholders.

Generation is optional. Nothing in the package reads the generated file at
runtime, so applications that do not use TypeScript need no setup.

## Generate the definitions

```bash
php artisan lingua:types
```

The command reads the **reference locale** (the resolved default locale, see
[locale resolution](./locale-resolution.md#fallback-translations)) and writes
`resources/js/lingua-types.ts` by default. Change the path in
`config/lingua.php`:

```php
'types' => [
    'output' => 'resources/js/lingua-types.ts',
],
```

Or override it for one run:

```bash
php artisan lingua:types --output=resources/js/types/lingua.ts
```

A relative path is resolved from the application root; an absolute path is used
as-is.

The output has two exports:

```ts
// resources/js/lingua-types.ts
export interface TranslationMessages {
  "messages.welcome": "Welcome!";
  "messages.greeting": "Hello, :name!";
  "messages.apples": {
    "one": ":count apple";
    "other": ":count apples";
  };
}

export type TranslationKey = keyof TranslationMessages;
```

## Check mode

Use `--check` in CI or a pre-commit hook. It never writes a file; it exits with
a failure when the file is missing or stale:

```bash
php artisan lingua:types --check
```

## Which keys are generated

The command uses the same loaders and fallback logic as the shared Inertia
payload, so the generated keys are the keys the frontend can resolve:

| Catalog | Generated key | Reason |
|---------|---------------|--------|
| PHP `messages.php` → `['welcome' => 'Welcome']` | `messages.welcome` | The group is the first dotted segment. |
| PHP nested array `['nested' => ['deep' => 'x']]` | `messages.nested.deep` | Nested maps are traversed with dots. |
| JSON `{"nested": {"deep": "x"}}` | `nested.deep` | Nested maps are traversed with dots. |
| JSON `{"auth.login": "Login"}` | `auth.login` | A literal top-level key is matched exactly. |
| JSON `{"auth": {"login": "Nested"}}` with a literal `"auth.login"` | `auth.login` → the literal value | An exact flat key wins over nested traversal, as at runtime. |
| Plural map `['one' => ':count apple', 'other' => ':count apples']` | `messages.apples` with an object map of category to literal message | `__()` rejects the key; `choice()` uses the forms and their placeholders. |

Rules that follow the runtime lookup:

- A nested key that contains a dot is not emitted, because dot traversal cannot
  reach it.
- Non-string leaves (numbers, booleans, `null`, lists) are not emitted, because
  `__()` returns the key unchanged for them.
- PHP groups listed in `excluded_groups` are omitted, because the middleware
  payload omits them too.
- Both the PHP and JSON translation drivers are supported.

Only the reference locale is read. Translation strings from other locales do not
change the generated file.

## Use the types in React

Install and configure [`@tooinfinity/lingua-react`](../packages/lingua-react/README.md),
then pass the generated interface to the hook generic:

```tsx
import { useTranslations } from '@tooinfinity/lingua-react';
import type { TranslationMessages } from '@/lingua-types';

function Welcome() {
  const { __, choice } = useTranslations<TranslationMessages>();

  __('messages.greeting', { name: 'Ada' }); // valid
  __('messages.welcome');                   // valid
  __('messages.greeting', { username: 'Ada' }); // TypeScript error
  __('messages.greeting');                       // TypeScript error
  __('messages.missing');                        // TypeScript error
  __('messages.apples');                         // TypeScript error: use choice()

  choice('messages.apples', 2);                  // valid
  choice('messages.items', 3, { name: 'Ada' });  // valid when items uses :name
  choice('messages.welcome', 1);                 // TypeScript error: not a plural key
}
```

The adapter checks the catalog contract at compile time only:

- A string key for `__()`, or a plural key for `choice()`, must exist in
  `TranslationMessages`.
- `__()` rejects plural keys because it returns the key for them; `choice()`
  rejects string keys.
- Placeholder names come from the literal message type. `:name`, `:Name`, and
  `:NAME` all require `name`.
- The replacements object is required when the message has placeholders, and
  unknown names are rejected.
- A message without placeholders accepts no replacements argument.
- `choice()` always injects `:count`, so `count` is not part of its
  replacements type.

The generated interface is a normal TypeScript interface, so you can extend it
for keys that are shared at runtime but absent from the reference locale.

`useTranslations()` without the generic keeps the existing untyped
`TranslateFunction`, so current applications need no changes.

## Limitations

- Types are compile-time only. Runtime lookup, fallback, and interpolation are
  unchanged.
- The reference locale defines the key set. A key that exists only in another
  locale is not part of the generated interface.
- The command does not parse catalogs into the React adapter and the adapter
  does not read translation files; the PHP package stays the single catalog
  owner.
