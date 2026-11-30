# @tooinfinity/lingua-react

React bindings for [Laravel Lingua](https://github.com/tooinfinity/lingua) - seamless translations with Inertia.js.

[![npm version](https://img.shields.io/npm/v/@tooinfinity/lingua-react)](https://www.npmjs.com/package/@tooinfinity/lingua-react)
[![TypeScript](https://img.shields.io/badge/TypeScript-Ready-blue.svg)](https://www.typescriptlang.org/)
[![License](https://img.shields.io/npm/l/@tooinfinity/lingua-react)](LICENSE.md)

## Table of Contents

- [Installation](#installation)
- [Quick Start](#quick-start)
- [Basic Usage](#basic-usage)
- [API Reference](#api-reference)
- [TypeScript](#typescript)

---

## Installation

```bash
npm install @tooinfinity/lingua-react
```

**Requirements:**
- React 18+ or 19+
- @inertiajs/react 2.0+ or 3.0+
  - Note: Inertia 3 requires React 19
- Laravel Lingua (PHP package) installed on backend

---

## Quick Start

### Use translations in any component

```tsx
import { useTranslations } from '@tooinfinity/lingua-react';

function Welcome() {
  const { __ } = useTranslations();

  return <h1>{__('messages.welcome')}</h1>;
}
```

**That's it!** Your Laravel translations are now available in React.

---

## Basic Usage

### The `__()` Translation Function

```tsx
import { useTranslations } from '@tooinfinity/lingua-react';

function MyComponent() {
  const { __ } = useTranslations();

  return (
    <div>
      {/* Simple key */}
      <h1>{__('messages.welcome')}</h1>
      
      {/* With placeholder replacement (Laravel :placeholder syntax) */}
      <p>{__('messages.greeting', { name: 'John' })}</p>
      
      {/* Returns the key if translation not found */}
      <span>{__('unknown.key')}</span> {/* Output: "unknown.key" */}
    </div>
  );
}
```

### Access Locale Information

```tsx
import { useTranslations } from '@tooinfinity/lingua-react';

function LanguageInfo() {
  const { locale, locales, direction, isRtl } = useTranslations();

  return (
    <div dir={direction}>
      <p>Current: {locale}</p>           {/* "en" */}
      <p>Available: {locales.join(', ')}</p> {/* "en, fr, ar" */}
      <p>Direction: {direction}</p>      {/* "ltr" or "rtl" */}
      <p>Is RTL: {isRtl ? 'Yes' : 'No'}</p>
    </div>
  );
}
```

### Switch Locales (Example)

```tsx
import { router } from '@inertiajs/react';
import { useTranslations } from '@tooinfinity/lingua-react';

function LocaleSwitcher() {
  const { locale, locales } = useTranslations();

  const switchLocale = (newLocale: string) => {
    // Laravel Lingua registers the locale-switch route with no prefix by
    // default, so the endpoint is `/locale`. If you configured a custom route
    // prefix (e.g. `lingua`), use `/<prefix>/locale` instead (e.g. `/lingua/locale`).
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

---

## API Reference

### Hooks

#### `useTranslations()`

Basic hook for accessing translations from Inertia shared props.

```tsx
const { __, locale, locales, direction, isRtl, translations } = useTranslations();
```

| Return | Type | Description |
|--------|------|-------------|
| `__` | `(key, replacements?) => string` | Translation function |
| `locale` | `string` | Current locale |
| `locales` | `string[]` | Available locales |
| `direction` | `'ltr' \| 'rtl'` | Text direction |
| `isRtl` | `boolean` | RTL flag |
| `translations` | `object` | Raw translations |

---

## TypeScript

All types are exported:

```tsx
import type { 
  LinguaProps,
  LinguaPageProps,
  TranslateFunction, 
  TranslationValue,
  UseTranslationsReturn,
} from '@tooinfinity/lingua-react';
```

### Typed translation payload

Translation values form a recursive tree: leaves are strings (the values the
PHP Lingua package emits, which may contain Laravel `:placeholder` syntax) and
internal nodes are objects grouping related messages.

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
  },
  direction: 'ltr',
  isRtl: false,
};
```

`TranslationValue` is `string | Record<string, TranslationValue>`, so nested
messages are fully typed and non-string leaves are rejected at compile time.
Access nested values at runtime via `useTranslations().__('messages.greeting')`
or by narrowing `LinguaProps['translations']`.

### Flat JSON keys containing dots

Laravel flat JSON translation files may use keys that contain dots, for example
`{ "auth.login": "Login" }`. A key is first matched as a literal own-property
of the translations object, so `useTranslations().__('auth.login')` resolves
that flat value. Only when there is no exact match does dot-notation
nested-path traversal apply (e.g. `__('messages.welcome')`).

When both a literal dotted key and a nested path could match, the exact flat
key takes precedence. Missing keys fall back to returning the key itself, and
`:placeholder` replacements work the same way for both shapes.

---

## License

MIT License. See [LICENSE.md](LICENSE.md).

## Continuous Integration

CI runs on every push to `main` and on every pull request targeting `main`. It is the
pull-request and release gate for the `@tooinfinity/lingua-react` package.

### CI checks

| Check | What it verifies |
|-------|------------------|
| **Test & build** | Strict TypeScript check (`npm run typecheck`), the automated test suite (`npm run test`, issue #21), and the production Vite build with declaration generation (`npm run build`). Runs across a Node.js × Inertia × React matrix covering the declared peer-dependency ranges. |
| **Published-package validation** | Packs the package with `npm pack`, verifies the tarball contains the runtime files, declaration files, package metadata, and export targets, then installs the packed artifact and resolves its public entry points. |
| **Dependency audit** | Runs `npm audit --omit=dev` against the lock-file-based tree to verify the production-dependency surface is vulnerability-free. The package declares no runtime dependencies (only peer dependencies provided by consumers). Dev-tooling findings are tracked via Dependabot; any production/runtime vulnerability blocks merge, and exceptions require a documented exemption approved by a maintainer. |

### Node.js and peer-dependency matrix

The Node.js matrix targets actively supported LTS releases aligned with the declared
`engines.node` (`>=18.0.0`). The Inertia/React combinations validate the declared
peer-dependency ranges (`@inertiajs/react ^2.0.0 \|\| ^3.0.0` with React 18/19, where
Inertia 3 requires React 19).

### Required status checks before merging

Maintainers should require the following status checks to pass before merging a pull
request:

- `Test & build`
- `Published-package validation`
- `Dependency audit`

Obsolete runs for the same pull request or branch are auto-cancelled via concurrency
controls, and third-party GitHub Actions are pinned to immutable commit SHAs.
