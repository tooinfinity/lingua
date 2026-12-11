# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Added opt-in generated catalog types through `useTranslations<TranslationMessages>()`. The generic types `__` keys from the generated interface, infers placeholder names from literal messages (`:name`, `:Name`, and `:NAME` all require `name`), requires replacement values when placeholders are present, rejects unknown replacement names, and keeps `useTranslations()` without the generic source-compatible. Plural entries are typed through `choice()`, which rejects string keys, accepts only plural keys, and checks non-count placeholder names. Added the `TranslationPlaceholders`, `TranslateReplacements`, `TranslateArguments`, `TypedTranslateFunction`, `TypedChoiceFunction`, `MessageKeys`, `PluralKeys`, `ChoiceArguments`, and `ChoiceReplacements` type exports (#103).
- Added `choice(key, count, replacements?)` to `useTranslations()` for locale-aware pluralization. It consumes the canonical plural catalog map from the PHP package, selects the CLDR category with `Intl.PluralRules` using the active payload locale, interpolates `:count` and other replacement values, reflects locale changes without stale memoized results, returns the key for a missing or invalid definition, and leaves `__()` unchanged (#106).
- Added the `PluralCategory`, `PluralForms`, and `ChoiceFunction` type exports.
- Added opt-in missing translation diagnostics: `useTranslations({ warnOnMissing, onMissingTranslation })` reports unresolved keys with the active locale, deduplicates repeats per locale and key, never includes interpolation values, and emits no console warnings in production builds (#105).
- Expose the backend-generated `localeSwitchEndpoint` through `useTranslations()` and update the locale-switching docs; older payloads fall back to `/locale` (#54).
- Added runtime and compile-time tests for the shared Inertia payload contract, and CI now verifies the adapter fixture matches the canonical fixture maintained by `tooinfinity/lingua` (#53).
- Added real `react-dom/server` rendering coverage in a Node environment and
  `hydrateRoot` coverage to verify `useTranslations()` renders and hydrates
  without recoverable errors.

### Breaking Changes

- **Major release required:** `TranslationValue` now models recursive JSON-compatible maps, lists, and scalar leaves (`string`, `number`, `boolean`, and `null`) emitted by Laravel Lingua ([#94](https://github.com/tooinfinity/lingua/issues/94)). Consumers that access nested translation values directly must narrow arrays and non-string values before using them as message maps. The `__()` helper remains string-returning and falls back to the key for non-string terminal values.
- **Major release required:** the package is ESM-only; CommonJS `require()` is
  no longer advertised or supported. Consumers must migrate to ESM imports or
  an ESM-capable bundler. This removes the unusable CJS entry point, which
  failed through the declared `@inertiajs/react` peer dependency.
- **Major release required:** the declared minimum Node.js version is raised
  from 18 to 20. Node 18 is outside the supported range.

### Fixed

- The npm publish workflow now runs type checks and tests before release packaging. Manual dry runs skip the post-publish version-skew check.
- `applyReplacements()` now supports Laravel's `:Key` and `:KEY` placeholder forms, applying the matching casing to replacement values while preserving literal-safe insertion and longest-first prefix handling.

## [1.4.1] - 2026-12-02

### Breaking Changes

- None.

### Fixed

- `applyReplacements()` no longer corrupts placeholder keys when one key is a
  prefix of another (e.g. `:name` inside `:name_count`). Replacement keys are
  now applied longest-first so `:name_count` is matched as a whole before
  `:name` can consume its leading segment.
- Published npm tarball no longer includes test-only type declarations
  (`dist/useTranslations.test.d.ts`, `dist/useTranslations.types.test.d.ts`).
  Test files are excluded from `tsc --emitDeclarationOnly` so only public
  source declarations ship to consumers.

## [1.4.0] - 2026-12-01

### Breaking Changes

- None.

## [1.3.0] - 2026-12-01

### Added

- **Inertia 3 compatibility** - Added `@inertiajs/react` 3.0+ to the supported peer dependency range

### Changed

- Dropped support for `@inertiajs/react` 1.0+; supported range is now `^2.0.0 || ^3.0.0`
  - Note: Inertia 3 requires React 19 (per `@inertiajs/react` peer requirements)
- CI matrix covering Node 18/20/22 against Inertia 2 + React 18 and Inertia 3 + React 19

### Breaking Changes

- Removed the following previously-public exports that were available in `v1.2.0`:
  - `LinguaProvider` — React context provider for global translation state
  - `LocaleSwitcher` — pre-built accessible locale-switcher component
  - `useLazyTranslations` hook — automatic lazy loading with loading states
  - `fetchTranslationGroup(group)`, `fetchTranslationGroups(groups)`, `fetchAvailableGroups()`, `createLazyLoader(options)` — low-level lazy-loading functions
  - CSRF helpers (`getCSRFToken()` and related options)
  - TypeScript types: `LinguaContextValue`, `LinguaProviderProps`, `UseLazyTranslationsOptions`, `UseLazyTranslationsReturn`, `TranslationGroupResponse`, `TranslationsResponse`, `AvailableGroupsResponse`, `LazyLoadOptions`, `LocaleSwitcherProps`

  Migration guidance: replace `LinguaProvider` + `useLazyTranslations` with per-route translation groups loaded via Laravel middleware-group lazy loading, and replace `LocaleSwitcher` with the hand-rolled locale-switcher example documented in the README. The package now exposes only the `useTranslations`-based API (`useTranslations()`, `__()`, `locale`, `locales`).

## [1.2.0] - 2026-01-21

### Added

- **LinguaProvider** - React context provider for global translation state management
  - Wraps your app to enable automatic lazy loading features
  - Automatically merges lazy-loaded translations with initial Inertia props
  - Caches loaded groups to prevent duplicate requests
  - Re-fetches translations when locale changes
  - Exposes `useLinguaContext()` hook for direct context access

- **useLazyTranslations Hook** - Automatic lazy loading with loading states
  - `groups` option - Specify translation groups to auto-load on mount
  - `eager` option - Control automatic vs manual loading (default: true)
  - `onError` callback - Handle loading errors
  - Returns `isLoading`, `isLoaded`, `error`, `reload()`, `loadGroup()`, `loadGroups()`
  - Automatically reloads translations when locale changes

- **Lazy Loading Functions** - Low-level functions for manual control
  - `fetchTranslationGroup(group)` - Fetch single group via `GET /lingua/translations/{group}`
  - `fetchTranslationGroups(groups)` - Fetch multiple groups via `POST /lingua/translations`
  - `fetchAvailableGroups()` - Get available groups via `GET /lingua/groups`
  - `createLazyLoader(options)` - Factory function with custom base URL and headers

- **CSRF Token Support** - Automatic CSRF handling for POST requests
  - `getCSRFToken()` - Extract CSRF token from meta tag or cookie
  - Automatically includes `X-CSRF-TOKEN` header in POST requests
  - Supports Laravel's `<meta name="csrf-token">` and `XSRF-TOKEN` cookie
  - Configurable via `csrfToken`, `csrfSelector`, and `headers` options

- **New TypeScript Types**
  - `LinguaContextValue` - Context value interface
  - `LinguaProviderProps` - Provider component props
  - `UseLazyTranslationsOptions` - Hook options interface
  - `UseLazyTranslationsReturn` - Hook return type
  - `LinguaPageProps` - Wrapper type for Inertia page props
  - `TranslationGroupResponse`, `TranslationsResponse`, `AvailableGroupsResponse` - API response types
  - `LazyLoadOptions` - Options for lazy loading functions with CSRF fields

- `translations` property in `useTranslations()` return value - Access raw translations object

### Changed

- **Breaking**: LocaleSwitcher default endpoint changed from `/locale` to `/lingua/locale` to match Laravel Lingua's route
- Improved `useTranslations` hook with `useCallback` and `useMemo` for better performance
- Enhanced TypeScript types with better documentation and stricter typing
- Completely rewrote README with simpler, more explicit documentation
- Added Table of Contents and API Reference section to README

### Fixed

- Improved type safety by removing `any` types in translations handling
- SSR compatibility - Browser-only APIs are checked before access

## [1.1.2] - 2026-01-17

### Fixed

- Externalized `lucide-react` and `react/jsx-runtime` in Vite build config
- Fixed "does not provide an export named 'LocaleSwitcher'" error
- Reduced bundle size from 34KB to 10KB

## [1.1.1] - 2026-01-17

### Fixed

- Expanded `lucide-react` peer dependency from `^0.400.0 || ^0.500.0` to `>=0.400.0` to support newer versions (e.g., 0.562.0)

## [1.1.0] - 2026-01-17

### Added

- **LocaleSwitcher Component** - A pre-built, accessible locale switcher with shadcn UI styling
  - `dropdown` variant (default) - Button with dropdown menu for locale selection
  - `buttons` variant - Inline buttons for each available locale
  - `showFlag` prop - Display flag emojis alongside locale names
  - `endpoint` prop - Customizable API endpoint for locale switching (default: `/locale`)
  - `localeNames` prop - Override default display names for locales
  - `className` prop - Additional CSS classes for styling customization
  - Built-in support for 30+ languages with display names and flag emojis
  - Full keyboard navigation (Arrow keys, Enter, Escape, Tab)
  - ARIA labels and roles for screen reader accessibility
  - Click outside to close functionality
  - Dark mode support with Tailwind CSS `dark:` variants
  - Smooth transitions and animations
- `LocaleSwitcherProps` type export for TypeScript users
- `lucide-react` as optional peer dependency for icons (Globe, Check, ChevronDown)

### Changed

- Updated README.md with comprehensive LocaleSwitcher documentation
- Added Features section to README.md highlighting package capabilities

## [1.0.0] - 2025-01-14

### Added

- `useTranslations` hook for accessing Laravel Lingua translations in React components
- `__()` translation function with support for dot notation keys (e.g., `messages.welcome`)
- Parameter replacement support using Laravel's `:placeholder` syntax
- `locale` - current locale accessor (defaults to `'en'`)
- `locales` - available locales array accessor (defaults to `['en']`)
- Full TypeScript support with exported `LinguaProps` and `TranslateFunction` types
- Support for React 18+ and React 19+
- Support for @inertiajs/react 1.0+ and 2.0+
- ESM and CommonJS dual package distribution
- Source maps for debugging
