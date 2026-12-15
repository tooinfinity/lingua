# @tooinfinity/lingua-react

React bindings for [Laravel Lingua](https://github.com/tooinfinity/lingua) - seamless translations with Inertia.js.

[![npm version](https://img.shields.io/npm/v/@tooinfinity/lingua-react)](https://www.npmjs.com/package/@tooinfinity/lingua-react)
[![npm downloads](https://img.shields.io/npm/dt/@tooinfinity/lingua-react)](https://www.npmjs.com/package/@tooinfinity/lingua-react)
[![TypeScript](https://img.shields.io/badge/TypeScript-Ready-blue.svg)](https://www.typescriptlang.org/)
[![License](https://img.shields.io/npm/l/@tooinfinity/lingua-react)](LICENSE.md)

## Table of Contents

- [Installation and compatibility](#installation-and-compatibility)
  - [Laravel Lingua payload compatibility](#laravel-lingua-payload-compatibility)
- [Quick start](#quick-start)
- [Translation API](#translation-api)
  - [The `__()` translation function](#the---translation-function)
  - [Namespaces and translation groups](#namespaces-and-translation-groups)
  - [Flat JSON keys containing dots](#flat-json-keys-containing-dots)
  - [Missing keys and fallback behavior](#missing-keys-and-fallback-behavior)
  - [Missing translation diagnostics](#missing-translation-diagnostics)
- [Rich translations with `<Trans>`](#rich-translations-with-trans)
- [Interpolation](#interpolation)
- [Pluralization](#pluralization)
- [TypeScript](#typescript)
- [Locale switching and RTL](#locale-switching-and-rtl)
- [LanguageSwitcher (UI component)](#languageswitcher-ui-component)
- [Troubleshooting and integration](#troubleshooting-and-integration)
- [API reference](#api-reference)
- [License](#license)
- [Continuous integration](#continuous-integration)

---

## Installation and compatibility

### Prerequisites

- **Node.js** `>=20.0.0` (declared in `engines.node`; CI tests Node 20, 22, and 24)
- **React** `^18.0.0 || ^19.0.0` and **React DOM** `^18.0.0 || ^19.0.0`
- **@inertiajs/react** `^2.0.0 || ^3.0.0`
  - Inertia 3 requires React 19
- **Laravel Lingua** (PHP package) installed and configured on the backend

The adapter declares no runtime dependencies of its own. React, React DOM, and `@inertiajs/react` are peer dependencies that your application must provide.

### Module format

`@tooinfinity/lingua-react` is ESM-only. Import it with `import` in your application or use a bundler configured to consume ESM packages. CommonJS `require()` is not supported.

### Install the adapter

```bash
npm install @tooinfinity/lingua-react
```

### Backend setup (Laravel Lingua)

The React adapter reads translations that Laravel Lingua exposes through Inertia shared props. Install and configure the Laravel core package first, then make sure the `lingua` payload is shared with your Inertia pages.

See the [Laravel Lingua installation and configuration guide](https://github.com/tooinfinity/lingua) for backend setup, translation loading, group registration, and the locale-switch route.

### Expected Inertia shared props

Laravel Lingua shares a `lingua` object on each Inertia page. The adapter reads it from `usePage()`:

```ts
interface LinguaProps {
  locale: string;
  locales: string[];
  translations: Record<string, TranslationValue>;
  direction: 'ltr' | 'rtl';
  isRtl: boolean;
  /** Optional for compatibility with older Laravel Lingua payloads. */
  localeSwitchEndpoint?: string;
  /** Display metadata for every supported locale, keyed by normalized locale code. */
  localeMetadata?: Record<string, LocaleMetadata>;
}

interface LocaleMetadata {
  /** Label shown in locale selectors (defaults to the locale code). */
  displayName: string;
  /** Name in the locale's own script (defaults to the locale code). */
  nativeName: string;
  /** Text direction for the locale (`'ltr'` or `'rtl'`). */
  direction: 'ltr' | 'rtl';
}
```

Consumers do not need to construct this object; the Laravel core package populates it. If `lingua` is absent, the adapter falls back to safe defaults (see [Missing keys and fallback behavior](#missing-keys-and-fallback-behavior)).

### Laravel Lingua payload compatibility

The supported integration contract is the `lingua` Inertia payload documented above. This adapter supports Laravel Lingua releases whose payload contains `locale`, `locales`, `translations`, `direction`, and `isRtl` with the documented value shapes. Newer Laravel Lingua releases also provide `localeSwitchEndpoint` and `localeMetadata`; older payloads remain supported and the hook falls back to `/locale` and `{}` respectively. The packages are versioned independently; there is no one-to-one PHP and npm version pairing, so check the payload contract rather than comparing version numbers.

The canonical payload fixture is maintained by the [Laravel Lingua package](https://github.com/tooinfinity/lingua/blob/main/tests/Fixtures/lingua-contract.json). Both packages live in one repository and both test against it, and the adapter CI verifies its local test fixture matches the PHP-owned source. A backward-compatible payload extension requires an intentional adapter/type update and fixture review; renaming or removing fields or changing their value types is a breaking integration change and must be coordinated across repositories with migration guidance. If a future contract needs runtime version negotiation, add an explicit payload version through a coordinated change rather than inferring it from package versions.

---

## Quick start

### Use translations in any component

```tsx
import { useTranslations } from '@tooinfinity/lingua-react';

function Welcome() {
  const { __ } = useTranslations();

  return <h1>{__('messages.welcome')}</h1>;
}
```

That's it. Your Laravel translations, exposed through Inertia shared props, are now available in React.

### Translate outside React components

Use `createTranslator()` when you need translations in ordinary modules, tests, or SSR-safe code where React hooks are unavailable. It reuses the same lookup, interpolation, and plural-resolution contract as `useTranslations()`:

```ts
import { createTranslator } from '@tooinfinity/lingua-react/translator';

const translator = createTranslator({ locale, translations });

translator.__('welcome.title');
translator.__('greeting', { name: 'Ada' });
translator.choice('messages.apples', 5);
```

It accepts the active locale and the translations catalog (the same `translations` object from the `lingua` Inertia payload) and returns `__`, `choice`, `locale`, and `translations`. Missing keys and non-string values return the key unchanged, matching `useTranslations()`. It declares no runtime dependencies beyond the package itself and works in Node and bundlers.

The standalone entry intentionally imports neither React nor `@inertiajs/react`, so importing from `@tooinfinity/lingua-react/translator` adds no React dependency to the consumer's module graph. The root entry (`@tooinfinity/lingua-react`) re-exports `createTranslator` as well, but its module graph also includes `useTranslations()`, which statically imports React and Inertia.

---

## Translation API

### The `__()` translation function

`useTranslations()` returns a translation function named `__` (Laravel convention). Call it with a dot-separated key and an optional replacements object:

```tsx
import { useTranslations } from '@tooinfinity/lingua-react';

function MyComponent() {
  const { __ } = useTranslations();

  return (
    <div>
      {/* Simple key (nested group) */}
      <h1>{__('messages.welcome')}</h1>

      {/* With :placeholder replacement */}
      <p>{__('messages.greeting', { name: 'John' })}</p>

      {/* Missing key returns the key itself */}
      <span>{__('unknown.key')}</span> {/* Output: "unknown.key" */}
    </div>
  );
}
```

#### Key lookup precedence

1. **Exact flat-key match first** — if the key exists as a literal own-property of the translations object (for example `{ "auth.login": "Login" }` from a Laravel flat JSON file), that value is returned.
2. **Dot-notation nested traversal** — otherwise the key is split on `.` and traversed as a nested path (for example `messages.welcome` resolves `translations.messages.welcome`).
3. **Fallback** — when there is no exact match and no nested path, or the resolved value is not a string, the key itself is returned.

When both a literal dotted key and a nested path could match, the exact flat key wins. The payload can contain JSON-compatible maps, lists, and scalar values, but `__()` intentionally returns strings only: it does not coerce numbers, booleans, `null`, lists, or maps. Read `translations` directly when an application needs those values.

### Namespaces and translation groups

Laravel Lingua emits grouped PHP translations as nested objects. For example, PHP group `messages` with key `welcome` becomes:

```json
{
  "messages": {
    "welcome": "Welcome",
    "greeting": "Hello :name"
  }
}
```

Access it with the group name as the first segment:

```tsx
__('messages.welcome'); // "Welcome"
__('messages.greeting', { name: 'John' }); // "Hello John"
```

Nested groups are supported to any depth:

```tsx
// { "nested": { "group": { "deep": "Deeply nested value" } } }
__('nested.group.deep'); // "Deeply nested value"
```

The adapter itself has no concept of a separate "namespace" argument — a group is simply the first segment of the dot-separated key. Laravel Lingua is responsible for how PHP groups map into the shared `translations` object.

### Flat JSON keys containing dots

Laravel flat JSON translation files may use keys that contain dots, for example `{ "auth.login": "Login" }`. A key is first matched as a literal own-property of the translations object, so `__('auth.login')` resolves that flat value. Only when there is no exact match does dot-notation nested-path traversal apply (e.g. `__('messages.welcome')`).

When both a literal dotted key and a nested path could match, the exact flat key takes precedence:

```ts
// translations: { "auth.login": "Flat value", auth: { login: "Nested value" } }
__('auth.login'); // "Flat value"  (exact flat key wins)

// translations: { auth: { login: "Nested value" } }
__('auth.login'); // "Nested value"  (no exact flat match, fall back to traversal)
```

`:placeholder` replacements work the same way for both flat and nested shapes.

### Missing keys and fallback behavior

If a translation cannot be resolved, `__()` returns the key itself. This is the adapter's defensive fallback so the UI never renders `undefined`:

```tsx
__('messages.does-not-exist'); // "messages.does-not-exist"
__('pages.missing');           // "pages.missing"
```

If the Laravel payload is absent entirely, `useTranslations()` returns safe defaults:

| Return | Default |
|--------|---------|
| `__` | returns the key unchanged |
| `locale` | `'en'` |
| `locales` | `['en']` |
| `direction` | `'ltr'` |
| `isRtl` | `false` |
| `localeMetadata` | `{}` |
| `translations` | `{}` |

### Missing translation diagnostics

Diagnostics for unresolved keys are opt-in and off by default. Pass options to
`useTranslations()`:

```tsx
const { __ } = useTranslations({
  warnOnMissing: true,
  onMissingTranslation: ({ key, locale }) => report(key, locale),
});
```

| Option | Default | Behavior |
|--------|---------|----------|
| `warnOnMissing` | `false` | Emits one `console.warn` per unresolved key and locale. Production builds never emit these warnings. |
| `onMissingTranslation` | none | Called once per unresolved key and locale. Adds no console output. |

- A key is unresolved when `__()` falls back to returning the key. This includes values that resolve to a non-string terminal value, such as numbers, booleans, `null`, lists, and maps.
- Reports contain the key and the active locale only. Interpolation values are never included.
- Repeated lookups of the same key and locale are reported once per hook instance. After a locale switch, the key is reported again for the new locale.
- The return behavior is unchanged: `__()` still returns the key for unresolved keys.
- The adapter does not resolve fallback locales itself; the PHP package sends the resolved payload.
- These options do not enable the PHP package's diagnostics. Configure each runtime separately; see [Missing translation diagnostics](https://github.com/tooinfinity/lingua/blob/main/docs/translations.md#missing-translation-diagnostics).

---

## Interpolation

Translation strings may contain Laravel-style placeholders written as `:name`. Pass a replacements object as the second argument to `__()`:

```tsx
__('messages.greeting', { name: 'Jane' }); // "Hello Jane"
__('messages.repeated', { name: 'Jane' }); // "Jane and Jane"
__('count: :n', { n: 5 });                 // "count: 5"
__('Hello :name / :Name / :NAME', { name: 'jane' }); // "Hello jane / Jane / JANE"
```

### Placeholder syntax

- Write placeholders as `:key` in the translation string. Laravel-compatible case variants are also supported:
  - `:Key` uppercases the first character of the key and replacement value.
  - `:KEY` uppercases both entirely.
- Keys are matched **literally**, so placeholder keys containing regex metacharacters (`.`, `*`, `+`, `?`, `[`, `]`, `(`, `)`, `{`, `}`, `|`, `^`, `$`, `\`) are treated as plain text, not regex patterns:

```tsx
__('v: :ver.sion', { 'ver.sion': '1.3.0' }); // "v: 1.3.0"
__('x: :a*b', { 'a*b': 'z' });               // "x: z"
```

### Literal-safe replacement semantics

Replacement values are inserted **literally**. `$`-based replacement tokens (`$&`, `$'`, `$``, `$1`, `$$`, `$_`) and backslashes are **not** interpreted:

```tsx
__('v: :val', { val: '$&' });   // "v: $&"      (not the matched text)
__('v: :val', { val: '$1' });   // "v: $1"      (not a backreference)
__('p: :path', { path: '\\d+' });// "p: \d+"    (not a regex escape)
```

### Missing placeholders

Placeholders present in the string but absent from the replacements object are left unchanged:

```tsx
__('Hello :name', { missing: 'x' }); // "Hello :name"
```

Numeric replacement values are stringified consistently:

```tsx
__('count: :n', { n: 5 });   // "count: 5"
__('count: :n', { n: 0 });   // "count: 0"
__('price: :p', { p: 9.99 }); // "price: 9.99"
```

---

## Rich translations with `<Trans>`

Sometimes a translation needs to include React elements — links, emphasis, or other inline components — rather than plain text. The `<Trans>` component renders a Laravel translation string as React nodes, replacing `<tag>...</tag>` spans with registered React elements and injecting the translated inner text as their children. No `dangerouslySetInnerHTML` is used.

### Placeholder syntax

Write component placeholders in the translation string as i18next-style wrapping tags:

```php
// lang/en/messages.php (Laravel Lingua side)
return [
    'terms.accept' => 'I accept the <terms>terms and conditions</terms> and <strong>will comply</strong>.',
];
```

Then register the elements keyed by tag name:

```tsx
import { Trans } from '@tooinfinity/lingua-react';

<Trans
  i18nKey="terms.accept"
  components={{
    terms: <a href="/terms" />,
    strong: <strong />,
  }}
/>
```

This renders:

```html
I accept the <a href="/terms">terms and conditions</a> and <strong>will comply</strong>.
```

### Props

| Prop | Type | Description |
|------|------|-------------|
| `i18nKey` | `string` | Translation key resolved through `__()`. |
| `components` | `Record<string, ReactElement>` | Component placeholders keyed by the tag name used in the translation string. |
| `replacements?` | `Record<string, string \| number>` | Optional `:placeholder` replacements passed to `__()`. |

### Behaviour

- **Translated text is preserved.** The text inside each `<tag>...</tag>` span is injected as the `children` of the registered element via `React.cloneElement`, so surrounding text and inline markup render as React nodes without `dangerouslySetInnerHTML`.
- **Repeated placeholders.** The same tag used multiple times clones a fresh element for each occurrence.
- **Nested placeholders.** `<tag>` spans can nest; inner spans are recursively rendered as components inside the outer element.
- **`replacements` work alongside components.** Pass `:placeholder` replacements as the `replacements` prop; they are interpolated by `__()` before component parsing.
- **Missing keys follow existing `__()` behaviour.** When a key cannot be resolved, `__()` returns the key unchanged, which `<Trans>` renders as plain text. Components are not applied.
- **Missing components render text only.** When a `<tag>` span has no matching entry in `components`, its inner text is rendered without a wrapper element.
- **No HTML injection.** Translation text is never inserted as HTML. Use React elements in `components` for any markup.

### Examples

**Link and emphasis:**

```tsx
<Trans
  i18nKey="terms.accept"
  components={{
    terms: <a href="/terms" />,
    strong: <strong />,
  }}
/>
```

**With `:placeholder` replacement:**

```php
'welcome.user' => 'Welcome <strong>user</strong>, :name.',
```

```tsx
<Trans
  i18nKey="welcome.user"
  components={{ strong: <strong /> }}
  replacements={{ name: 'Ada' }}
/>
// Renders: Welcome <strong>user</strong>, Ada.
```

**Repeated placeholder:**

```php
'repeat' => 'Say <emphasis>hello</emphasis> and <emphasis>hello</emphasis> again.',
```

```tsx
<Trans i18nKey="repeat" components={{ emphasis: <em /> }}/>
// Renders: Say <em>hello</em> and <em>hello</em> again.
```

**Nested placeholder:**

```php
'nested' => 'Visit <a><strong>the site</strong></a> now.',
```

```tsx
<Trans
  i18nKey="nested"
  components={{ a: <a href="/site" />, strong: <strong /> }}
/>
// Renders: Visit <a href="/site"><strong>the site</strong></a> now.
```

**`asChild` wrappers (e.g. shadcn/ui `Button asChild`):**

When a component forwards its props to a single element child (Radix `Slot`/`asChild`), the translated text is placed on that innermost element instead of the wrapper:

```tsx
<Trans
  i18nKey="cta"
  components={{
    cta: <Button asChild><a href="/pricing" /></Button>,
  }}
/>
// Renders: Click <a href="/pricing">here</a>
```

### Limitations

- `<Trans>` is additive: it does not change `__()` or `choice()`, and it does not introduce a general message-formatting framework.
- `components` is a plain `Record<string, ReactElement>`; there is no compile-time checking of tag names against the translation string.
- Placeholders must use **paired tags**: every opening `<tag>` needs a matching closing `</tag>`. Unmatched opening tags and other angle-bracket markup are left as literal text.
- **Arbitrary HTML attributes in translation markup are not applied.** Attributes written on a `<tag>` inside the translation string (for example `<a href="/terms">`) are ignored; only the attributes of the registered React element in `components` are used. To set attributes such as `href`, `className`, or event handlers, pass them on the component element instead:

  ```tsx
  // The href below inside the translation string has no effect:
  'terms.accept' => 'I accept the <terms>terms and conditions</terms>.'

  <Trans
    i18nKey="terms.accept"
    components={{ terms: <a href="/terms" /> }}  // href is applied here
  />
  ```

---

## Pluralization

Lingua plural entries are maps of CLDR plural categories to messages. The PHP
package owns the catalog shape and the category-selection rules; the adapter
only applies them with the active locale from the shared payload:

```php
// lang/en/messages.php (PHP package side)
return [
    'apples' => ['one' => ':count apple', 'other' => ':count apples'],
];
```

```tsx
import { useTranslations } from '@tooinfinity/lingua-react';

function Basket() {
  const { choice } = useTranslations();

  return (
    <span>
      {choice('messages.apples', 5)}            {/* "5 apples" */}
      {choice('messages.items', 3, { name: 'Jane' })} {/* "3 items for Jane" */}
    </span>
  );
}
```

### Category selection

- Categories are `zero`, `one`, `two`, `few`, `many`, and `other`.
- The adapter selects the category with `Intl.PluralRules` and the payload
locale, so a locale switch selects new forms on the next render. Locale codes
with underscores (`zh_Hant_TW`) are converted to BCP-47 before use; an unknown
locale falls back to English rules.
- When the selected category is missing, the adapter uses `other`; when `other`
is also missing, it uses the first defined category in canonical order. The PHP
package applies the identical fallback.
- `:count` is always available, and other values use the same `:placeholder`
interpolation as `__()`.
- A missing key, or a value that is not a plural map, returns the key unchanged
and is offered to the opt-in diagnostics. `choice()` never throws during render.
- `__()` is unchanged: for a plural map it returns the key, because the resolved
value is not a string.

Both packages test the same shared fixture, so one definition and count produce
the same string in PHP and React. See the [Laravel Lingua pluralization
docs](https://github.com/tooinfinity/lingua/blob/main/docs/translations.md#pluralization)
for the canonical catalog shape.

---

## TypeScript

All public types are exported from the package:

```tsx
import type {
  ChoiceFunction,
  CreateTranslatorOptions,
  LinguaProps,
  LinguaPageProps,
  MissingTranslationInfo,
  PluralCategory,
  PluralForms,
  TranslateFunction,
  Translator,
  TranslationValue,
  UseTranslationsOptions,
  UseTranslationsReturn,
} from '@tooinfinity/lingua-react';
```

`createTranslator` is a value export alongside the hook:

```tsx
import { createTranslator, useTranslations } from '@tooinfinity/lingua-react';
```

### Translation payload types

`TranslationValue` models the recursive JSON-compatible tree the PHP Lingua package emits. Values may be strings (including `:placeholder` syntax), numbers, booleans, `null`, lists, or maps grouping related messages:

```ts
type TranslationValue =
  | string
  | number
  | boolean
  | null
  | TranslationValue[]
  | Record<string, TranslationValue>;
```

`LinguaProps` is the shared Inertia payload:

```ts
interface LinguaProps {
  locale: string;
  locales: string[];
  translations: Record<string, TranslationValue>;
  direction: 'ltr' | 'rtl';
  isRtl: boolean;
  /** Optional for compatibility with older Laravel Lingua payloads. */
  localeSwitchEndpoint?: string;
  /** Display metadata for every supported locale, keyed by normalized locale code. */
  localeMetadata?: Record<string, LocaleMetadata>;
}

interface LocaleMetadata {
  /** Label shown in locale selectors (defaults to the locale code). */
  displayName: string;
  /** Name in the locale's own script (defaults to the locale code). */
  nativeName: string;
  /** Text direction for the locale (`'ltr'` or `'rtl'`). */
  direction: 'ltr' | 'rtl';
}
```

`LinguaPageProps` wraps it as an Inertia page prop:

```ts
interface LinguaPageProps {
  lingua: LinguaProps;
  [key: string]: unknown;
}
```

`TranslateFunction` is the type of `__`:

```ts
type TranslateFunction = (
  key: string,
  replacements?: Record<string, string | number>
) => string;
```

### Example payload

```tsx
import type { LinguaProps } from '@tooinfinity/lingua-react';

const lingua: LinguaProps = {
  locale: 'en',
  locales: ['en', 'fr', 'ar'],
  translations: {
    messages: {
      welcome: 'Welcome',
      greeting: 'Hello :name',
    },
    nested: {
      group: {
        deep: 'Deeply nested value',
      },
    },
    'auth.login': 'Login', // flat JSON dotted key
  },
  direction: 'ltr',
  isRtl: false,
  localeMetadata: {
    en: { displayName: 'English', nativeName: 'English', direction: 'ltr' },
    ar: { displayName: 'Arabic', nativeName: 'العربية', direction: 'rtl' },
  },
};
```

Access nested values at runtime via `useTranslations().__('messages.greeting')` or by narrowing `LinguaProps['translations']`:

```tsx
const node = lingua.translations.messages;
let leaf: string | undefined;
if (typeof node === 'object' && node !== null && !Array.isArray(node)) {
  const candidate = node.welcome;
  if (typeof candidate === 'string') {
    leaf = candidate;
  }
}
```

### What TypeScript does and does not guarantee

- `TranslationValue` models JSON-compatible payload values, but `__()` returns a string only. If its resolved terminal value is not a string, it returns the key unchanged; use `translations` directly to inspect numbers, booleans, `null`, lists, or maps.
- Without generated catalog types, TypeScript **cannot** verify that a particular key exists in the translations object, because translations are loaded at runtime from the Laravel payload. `__('messages.welcome')` type-checks even if `messages.welcome` is missing from the backend payload; at runtime the key itself is returned as the fallback.
- Do not rely on the type system for compile-time key validation unless you opt into generated catalog types (below).

### Generated catalog types (opt-in)

Run the Laravel core command to generate definitions from your reference locale:

```bash
php artisan lingua:types
```

The command writes `resources/js/lingua-types.ts` by default and exports a
`TranslationMessages` interface. Pass that interface to the hook generic to check
keys and placeholders at compile time:

```tsx
import { useTranslations } from '@tooinfinity/lingua-react';
import type { TranslationMessages } from '@/lingua-types';

const { __, choice } = useTranslations<TranslationMessages>();

__('messages.greeting', { name: 'Ada' });     // valid
__('messages.welcome');                       // valid
__('messages.greeting', { username: 'Ada' }); // TypeScript error
__('messages.greeting');                      // TypeScript error
__('messages.missing');                       // TypeScript error
__('messages.apples');                        // TypeScript error: use choice()

choice('messages.apples', 2);                 // valid
choice('messages.items', 3, { name: 'Ada' }); // valid when items uses :name
choice('messages.welcome', 1);                // TypeScript error: not a plural key
```

- Placeholder names are inferred from the literal message type. `:name`,
  `:Name`, and `:NAME` all require `name`.
- Placeholder values are required when present, and unknown replacement names
  are rejected.
- A message without placeholders accepts no replacements argument.
- Plural entries are generated as object maps, so `__()` rejects them and
  `choice()` accepts them. `choice()` always injects `:count`, so `count` is not
  a replacement name.
- Calling `useTranslations()` without the generic returns the existing untyped
  `TranslateFunction`, so current code is source-compatible.
- The adapter only consumes the generated types. It does not parse catalogs or
  regenerate types, and generation stays optional at runtime.

Generation rules, `--check` mode, and driver-specific key semantics are covered
in the [type generation guide](https://github.com/tooinfinity/lingua/blob/main/docs/type-generation.md).

---

## Locale switching and RTL

### The locale-switch flow

Changing the locale is a backend responsibility owned by Laravel Lingua. Laravel Lingua registers a locale-switch route that accepts `POST` with a `locale` field. From React, trigger the switch with Inertia (typically `router.post`) and let the backend validate the locale, store it in the session, and return the updated page.

### Default endpoint

Laravel Lingua publishes the configured locale-switch route as `localeSwitchEndpoint` in the Inertia payload. Use that value so applications with a custom route prefix do not need to hard-code it:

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

### Custom route prefix

The endpoint is generated from Laravel Lingua's registered named route (`lingua.locale.update`), so it follows the configured route prefix. If the backend payload comes from an older Laravel Lingua release that does not include `localeSwitchEndpoint`, the adapter falls back to `/locale`.

### Locale and RTL metadata

`useTranslations()` exposes the current locale and direction from the shared payload:

```tsx
const { locale, locales, direction, isRtl } = useTranslations();

// <html dir={direction}>
// locale        // "en" | "fr" | "ar" (defaults to 'en')
// locales       // ["en", "fr", "ar"] (defaults to ['en'])
// direction     // "ltr" | "rtl" (defaults to 'ltr')
// isRtl         // true | false (defaults to false)
```

`isRtl` is `true` when the current locale's direction is `rtl`. Use `direction` to set `dir` on the root element and `isRtl` to flip layout-specific UI:

```tsx
<div dir={direction}>
  {isRtl && <span>RTL layout</span>}
</div>
```

### Locale metadata for locale switchers

`useTranslations()` exposes `localeMetadata` — display metadata for every supported locale, keyed by normalized locale code. Use it to render a locale switcher with native labels without maintaining a separate locale configuration:

```tsx
import { router } from '@inertiajs/react';
import { useTranslations } from '@tooinfinity/lingua-react';

function LocaleSwitcher() {
  const { locale, locales, localeMetadata, localeSwitchEndpoint } = useTranslations();

  const switchLocale = (newLocale: string) => {
    router.post(localeSwitchEndpoint, { locale: newLocale });
  };

  return (
    <div>
      {locales.map((code) => {
        const meta = localeMetadata[code] ?? {
          displayName: code,
          nativeName: code,
          direction: 'ltr',
        };

        return (
          <button
            key={code}
            onClick={() => switchLocale(code)}
            disabled={code === locale}
            dir={meta.direction}
          >
            {meta.nativeName ?? meta.displayName}
          </button>
        );
      })}
    </div>
  );
}
```

`localeMetadata` defaults to `{}` when the backend payload omits it (older Laravel Lingua releases). Metadata is scoped to supported locales, so entries for unsupported locales are never exposed.

### Inertia navigation and form submission

Because the locale switch is an Inertia `POST`, the switch works with standard Inertia navigation and form submission. After the backend responds, Inertia re-renders the page with the new `lingua` payload, and `useTranslations()` reflects the updated `locale`, `locales`, `direction`, and `isRtl` on re-render.

Do not call the locale-switch endpoint from within `useTranslations()` or during render — trigger it from an event handler (click, form submit) to avoid loops.

## LanguageSwitcher (UI component)

`@tooinfinity/lingua-react` also exports a ready-made, styled `LanguageSwitcher`
component behind the `/ui` subpath. It is built on `useLocaleSwitcher()` and
Radix's Select primitive, so it only needs to be imported by consumers who want
a drop-in switcher — consumers who only use `useTranslations()` or
`useLocaleSwitcher()` never bundle its UI dependencies.

```tsx
import { LanguageSwitcher } from '@tooinfinity/lingua-react/ui';
import '@tooinfinity/lingua-react/ui/styles.css';

function LocaleSwitcher() {
  return <LanguageSwitcher />;
}
```

### Stylesheet

The component's styles are published separately and must be imported alongside
the component:

```tsx
import '@tooinfinity/lingua-react/ui/styles.css';
```

The package declares `"sideEffects": ["**/*.css"]`, so bundlers that honor that
field preserve the stylesheet while still tree-shaking the JavaScript modules.

### Theme variables

`LanguageSwitcher` is styled to match shadcn/ui's default Select and reads the
following shadcn semantic CSS custom properties from `:root`. It does not define
them itself, so your application must already set them up (for example via a
shadcn/ui theme, light or dark):

- `--background` → `bg-background`
- `--input` → `border-input`
- `--popover` / `--popover-foreground` → `bg-popover` / `text-popover-foreground`
- `--accent` / `--accent-foreground` → `bg-accent` / `text-accent-foreground`
- `--ring` → `focus-visible:ring-ring`

If you are not using shadcn/ui, define these custom properties on `:root` (or
scope them to the switcher) so the component renders with your theme.

### Props

| Prop | Type | Default | Description |
|------|------|---------|-------------|
| `className` | `string` | — | Extra classes merged onto the trigger button. |
| `align` | `'start' \| 'center' \| 'end'` | `'end'` | Dropdown alignment relative to the trigger. |
| `labelBy` | `'displayName' \| 'nativeName'` | `'displayName'` | Which `localeMetadata` field to render for each option (`'displayName'` e.g. "French", `'nativeName'` e.g. "Français"). |
| `aria-label` | `string` | `'Language'` | Accessible label for the trigger. |

The component reads `locale`, `locales`, `localeMetadata`, and `setLocale` from
`useLocaleSwitcher()` internally, so it follows the shared
`localeSwitchEndpoint` and skips the switch when the selected locale is already
active.

---

## Troubleshooting and integration

### Missing shared props

**Symptom:** `__()` returns every key unchanged; `locale` is `'en'`; `locales` is `['en']`; `isRtl` is `false`.

**Cause:** The `lingua` key is absent from the Inertia page props, so the adapter falls back to safe defaults.

**Fix:** Confirm Laravel Lingua is installed on the backend and shares the `lingua` prop with your Inertia pages. The adapter reads `props.lingua` via `@inertiajs/react`'s `usePage()`; it does not fetch translations itself.

### Unresolved keys

**Symptom:** `__('messages.welcome')` returns `"messages.welcome"` instead of the translation.

**Cause:** The key is not present in the `translations` payload for the current locale, or the resolved value is not a string.

**Fix:** Verify the backend translation file for the active locale contains the expected key and group name. Remember the lookup order: exact flat-key match first, then nested dot traversal. A missing key intentionally returns the key itself.

### Incorrect group names

**Symptom:** `__('messages.welcome')` fails but the translation exists.

**Cause:** The PHP translation group is registered under a different name than expected, so the backend nests it under a different first segment.

**Fix:** Match the key's first segment to the actual group name Laravel Lingua exposes in the payload (e.g. `__('admin.welcome')` if the group is `admin`). Group naming is owned by the Laravel core package, not the adapter.

### Route mismatches

**Symptom:** Clicking a locale switch produces a 404 or hits the wrong controller.

**Cause:** The endpoint used in `router.post()` does not match the route Laravel Lingua registered.

**Fix:** Read `localeSwitchEndpoint` from `useTranslations()` and pass it to `router.post()`. With older backend payloads, the hook falls back to `/locale`; upgrade Laravel Lingua to have the backend publish its configured route.

### Adapter vs Laravel core responsibilities

| Responsibility | Owner |
|----------------|-------|
| Loading PHP/JSON translation files | Laravel Lingua (backend) |
| Registering groups and locales | Laravel Lingua (backend) |
| Registering the locale-switch route and prefix | Laravel Lingua (backend) |
| Validating and storing the active locale | Laravel Lingua (backend) |
| Sharing the `lingua` payload via Inertia props | Laravel Lingua (backend) |
| Reading `props.lingua` and exposing `__`, `choice`, `locale`, `locales`, `direction`, `isRtl`, `localeSwitchEndpoint`, `translations` | `@tooinfinity/lingua-react` |
| Key lookup, placeholder interpolation, plural form selection, missing-key fallback | `@tooinfinity/lingua-react` |
| Triggering the locale switch from UI (e.g. `router.post`) | Your application |

The adapter does not fetch translations, validate locales, or define routes. For backend configuration and translation loading, refer to the [Laravel Lingua documentation](https://github.com/tooinfinity/lingua).

---

## API reference

### Hooks

#### `useTranslations(options?)`

```tsx
const { __, choice, locale, locales, direction, isRtl, localeSwitchEndpoint, translations } = useTranslations();

// With opt-in missing translation diagnostics
useTranslations({ warnOnMissing: true, onMissingTranslation: ({ key, locale }) => {} });
```

Reads the `lingua` payload from Inertia page props and returns:

| Return | Type | Description | Default when `lingua` absent |
|--------|------|-------------|------------------------------|
| `__` | `(key, replacements?) => string` | Translation function | returns the key unchanged |
| `choice` | `(key, count, replacements?) => string` | Plural form for a count, using the active locale's rules | returns the key unchanged |
| `locale` | `string` | Current locale | `'en'` |
| `locales` | `string[]` | Available locales | `['en']` |
| `direction` | `'ltr' \| 'rtl'` | Text direction | `'ltr'` |
| `isRtl` | `boolean` | Whether current locale is RTL | `false` |
| `localeSwitchEndpoint` | `string` | Locale-switch POST URL; falls back for older payloads | `'/locale'` |
| `localeMetadata` | `Record<string, LocaleMetadata>` | Display metadata per supported locale; defaults to `{}` | `{}` |
| `translations` | `Record<string, TranslationValue>` | Raw translations object | `{}` |

### Standalone translator

#### `createTranslator(options)`

```ts
import { createTranslator } from '@tooinfinity/lingua-react/translator';

const translator = createTranslator({ locale, translations });

translator.__('welcome.title');
translator.__('greeting', { name: 'Ada' });
translator.choice('messages.apples', 5);
```

#### `Trans(props)`

```tsx
import { Trans } from '@tooinfinity/lingua-react';

<Trans
  i18nKey="terms.accept"
  components={{
    terms: <a href="/terms" />,
    strong: <strong />,
  }}
/>
```

Renders a translation string as React nodes, replacing `<tag>...</tag>` spans with the registered elements. See [Rich translations with `<Trans>`](#rich-translations-with-trans) for the full API and examples.

A framework-independent translator built on the same engine as `useTranslations()`. It accepts the active locale and the translations catalog and returns:

| Return | Type | Description |
|--------|------|-------------|
| `__` | `(key, replacements?) => string` | Translation function; returns the key for missing or non-string values |
| `choice` | `(key, count, replacements?) => string` | Plural form for a count, using the active locale's rules |
| `locale` | `string` | Active locale |
| `translations` | `Record<string, TranslationValue>` | Raw translations object |

Unlike `useTranslations()`, it has no React dependency, no component lifecycle, and no opt-in diagnostics, so it is safe to use in ordinary modules, tests, and SSR-safe code.

### Types

| Export | Kind | Description |
|--------|------|-------------|
| `LinguaProps` | interface | Shared Inertia payload shape |
| `LocaleMetadata` | interface | Display metadata for a single supported locale |
| `LinguaPageProps` | interface | Inertia page-props wrapper (`{ lingua, ... }`) |
| `TranslationValue` | type | Recursive JSON-compatible value: string, number, boolean, `null`, list, or map |
| `TranslateFunction` | type | `(key, replacements?) => string` |
| `ChoiceFunction` | type | `(key, count, replacements?) => string` |
| `PluralCategory` | type | `'zero' \| 'one' \| 'two' \| 'few' \| 'many' \| 'other'` |
| `PluralForms` | type | `Partial<Record<PluralCategory, string>>` plural catalog map |
| `UseTranslationsReturn` | interface | Return type of `useTranslations()` |
| `MissingTranslationInfo` | interface | Unresolved key report: `{ key, locale }` |
| `UseTranslationsOptions` | interface | Opt-in diagnostics: `warnOnMissing`, `onMissingTranslation` |
| `CreateTranslatorOptions` | interface | Input to `createTranslator()`: `{ locale, translations }` |
| `Translator` | interface | Return type of `createTranslator()` |
| `TransProps` | interface | Props for `Trans`: `i18nKey`, `components`, optional `replacements` |

---

## License

MIT License. See [LICENSE.md](LICENSE.md).

## Continuous integration

The adapter is developed in `packages/lingua-react/` of the
[Laravel Lingua repository](https://github.com/tooinfinity/lingua). CI runs from
the repository root. The always-running `CI` workflow
(`.github/workflows/required-checks.yml`) calls `.github/workflows/lingua-react.yml`
when a change touches this package or the shared contract fixture, and reports
one required check that covers the `@tooinfinity/lingua-react` jobs. Releases and
manual publish dry runs use the separate `Publish lingua-react to npm` workflow,
triggered by a `lingua-react-v<version>` tag or by a manual run from `main`.

### CI checks

| Check | What it verifies |
|-------|------------------|
| **Test & build** | Strict TypeScript check (`npm run typecheck`), the automated test suite (`npm run test`, issue #21), and the production Vite build with declaration generation (`npm run build`). Runs on Node 20, 22, and 24 across an Inertia × React matrix covering the declared peer-dependency ranges. |
| **Published-package validation** | Packs the package with `npm pack`, verifies the tarball contains the ESM runtime and declarations (and no CJS runtime), then installs it in a clean consumer and checks the package-name ESM import succeeds while CommonJS `require()` is intentionally unavailable. Runs across Node 20/22/24 and the supported Inertia/React pairs. |
| **Dependency audit** | Runs `npm audit --omit=dev` against the lock-file-based tree to verify the production-dependency surface is vulnerability-free. The package declares no runtime dependencies (only peer dependencies provided by consumers). Dev-tooling findings are tracked via Dependabot; any production/runtime vulnerability blocks merge, and exceptions require a documented exemption approved by a maintainer. |

### Node.js and peer-dependency matrix

The package declares a minimum Node.js version of `>=20.0.0`. CI exercises Node 20, 22, and 24; this is the tested matrix, not a claim that every intervening Node.js version is tested. The Inertia/React combinations validate the declared peer-dependency ranges (`@inertiajs/react ^2.0.0 \|\| ^3.0.0` with React 18/19, where Inertia 3 requires React 19).

### Release workflow

Before publishing or packing a manual dry run, the `Publish lingua-react to npm` workflow installs dependencies, runs `npm run typecheck`, `npm run test`, and `npm run build`. A manual dispatch with `dry_run: true` then runs `npm pack --dry-run` without publishing. The npm latest-version check runs only after a real publish (release event or manual non-dry-run dispatch).

### Required status checks before merging

Maintainers should require the following status checks to pass before merging a pull request:

- `Test & build`
- `Published-package validation`
- `Dependency audit`

Obsolete runs for the same pull request or branch are auto-cancelled via concurrency controls, and third-party GitHub Actions are pinned to immutable commit SHAs.
