# Semantic Versioning Policy

This document defines how **@tooinfinity/lingua-react** (npm) handles public API changes. It follows the same principles as the sibling Laravel Lingua package (`tooinfinity/lingua` on Packagist); both packages version independently.

The package follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html) (`MAJOR.MINOR.PATCH`) so that developers never unexpectedly lose functionality after updating a package.

## 1. SemVer basics

| Segment | Meaning                                 | Example       |
| ------- | --------------------------------------- | ------------- |
| MAJOR   | Breaking changes to the public API      | 1.3.0 → 2.0.0 |
| MINOR   | New, backward-compatible functionality  | 1.3.0 → 1.4.0 |
| PATCH   | Backward-compatible bug fixes           | 1.3.0 → 1.3.1 |

The guiding rule: **existing applications must be able to upgrade without modifying their code**, unless a MAJOR release is explicitly published.

## 2. What counts as a public API

The following are explicit public contracts. Changing them incompatibly requires a MAJOR release:

- Package exports (the `exports` map in `package.json` and `./dist/index.d.ts`)
- Public hooks (`useTranslations`, …)
- Public components (if any are exported)
- Exported TypeScript types (`LinguaProps`, `LinguaPageProps`, `TranslateFunction`, `TranslationValue`, …)
- Hook return properties (`__`, `locale`, `locales`, `translations`, …)
- Public function signatures
- Supported peer dependency ranges (`react`, `react-dom`, `@inertiajs/react`)
- Documented integration behavior (Inertia shared props shape, locale switching, RTL)

Internal files, private helpers, and implementation details are **not** public APIs unless explicitly documented as supported.

## 3. Version increment examples

| Change                                           | Release | Example       |
| ------------------------------------------------ | ------- | ------------- |
| Fix interpolation behavior                       | PATCH   | 1.3.0 → 1.3.1 |
| Add an optional hook property                    | MINOR   | 1.3.0 → 1.4.0 |
| Add a new exported utility                       | MINOR   | 1.3.0 → 1.4.0 |
| Remove `useTranslations()`                       | MAJOR   | 1.3.0 → 2.0.0 |
| Remove `LinguaProvider`                          | MAJOR   | 1.3.0 → 2.0.0 |
| Rename `__` to `translate` without compatibility | MAJOR   | 1.3.0 → 2.0.0 |
| Change hook return types incompatibly            | MAJOR   | 1.3.0 → 2.0.0 |
| Drop React 18 support                            | MAJOR   | 1.3.0 → 2.0.0 |

## 4. The v1.3.0 situation (lesson learned)

`@tooinfinity/lingua-react` v1.2.0 exposed `LinguaProvider`, `LocaleSwitcher`, `useTranslations`, and `useLazyTranslations`. v1.3.0 removed three of those exports plus the low-level lazy-loading functions, CSRF helpers, and their TypeScript types.

Removing previously public exports is a **breaking API change**, even if the new implementation is simpler. Under strict SemVer the correct release would have been:

```
1.2.0 → 2.0.0
```

Alternatively, the maintainers could have preserved deprecated compatibility exports and removed them in the next major release. This policy exists so that distinction is made deliberately, documented, and never silent.

## 5. Breaking-change process

For any change that affects a documented or exported public contract:

1. **Identify the change** — determine whether it touches a public contract listed in section 2.
2. **Check backward compatibility** — can existing applications upgrade without modifying code?
3. **Choose the release type** — PATCH, MINOR, or MAJOR per SemVer.
4. **Provide migration guidance** — explain removed APIs, replacement APIs, and required code changes.
5. **Update the changelog** — add an explicit "Breaking Changes" section documenting the change.
6. **Validate before publishing** — test package exports, types (`tsc --noEmit`), and representative consumer applications.

## 6. Enforcement (keep it simple)

| Improvement                                    | Recommendation            |
| ---------------------------------------------- | ------------------------- |
| SemVer policy document                         | Yes (this document)       |
| Breaking Changes section in changelog          | Yes                       |
| PR template compatibility checklist            | Yes                       |
| Automated public API snapshot                  | Consider later            |
| Automated major-version enforcement            | Not necessary initially   |
| Complex release automation                     | No                        |

The PR template includes a "Public API Compatibility" checklist. The options are mutually exclusive in practice, and reviewers must verify the selected classification before approving.

## 7. Recommendations

- Follow SemVer for npm releases.
- Treat exports and TypeScript contracts as public.
- Document React and Inertia compatibility changes (peer dependency ranges).
- Require migration guidance for breaking changes.
- Maintain a changelog (Keep a Changelog format).
- Review public API compatibility in pull requests.
- Never silently remove documented functionality.
- Version independently of the Laravel Lingua package.

SemVer does not mean you can never simplify or remove an API. It means you communicate that change correctly and give consumers an appropriate upgrade path.

One focused GitHub issue should be created in this repository to establish and track adoption of this policy.
