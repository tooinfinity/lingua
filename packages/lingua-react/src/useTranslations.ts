import { usePage } from '@inertiajs/react';
import { useCallback, useMemo, useRef } from 'react';
import type {
  ChoiceFunction,
  LinguaProps,
  PluralCategory,
  PluralForms,
  TranslateFunction,
  TranslationValue,
  TypedChoiceFunction,
  TypedTranslateFunction,
  UseTranslationsOptions,
} from './types';

/**
 * Every CLDR plural category in canonical documentation order. The PHP package
 * uses the same names and order, so fallback selection is identical.
 */
const PLURAL_CATEGORIES: readonly PluralCategory[] = [
  'zero',
  'one',
  'two',
  'few',
  'many',
  'other',
];

/**
 * Resolve a dot-separated key by traversing nested objects. This keeps grouped
 * PHP translation payloads working (e.g. `{ messages: { welcome: "..." } }`
 * looked up as `messages.welcome`). Returns `undefined` when any segment is
 * missing or the path leads to a non-object intermediate.
 */
function resolveNested(
  translations: Record<string, TranslationValue>,
  keys: string[]
): unknown {
  let value: unknown = translations;

  for (const k of keys) {
    if (value === undefined || value === null) return undefined;
    if (typeof value === 'object' && value !== null) {
      value = (value as Record<string, unknown>)[k];
    } else {
      return undefined;
    }
  }

  return value;
}

/**
 * Resolve a translation key. An exact (flat dotted) key match wins so Laravel
 * flat JSON files stay compatible; nested traversal is the fallback.
 */
function resolveTranslation(
  translations: Record<string, TranslationValue>,
  key: string
): unknown {
  return Object.prototype.hasOwnProperty.call(translations, key)
    ? translations[key]
    : resolveNested(translations, key.split('.'));
}

/**
 * Check whether a resolved value is a plural catalog: a non-empty map of CLDR
 * plural categories to strings, using the canonical PHP representation.
 */
function isPluralForms(value: unknown): value is PluralForms {
  if (typeof value !== 'object' || value === null || Array.isArray(value)) {
    return false;
  }

  const entries = Object.entries(value);

  if (entries.length === 0) return false;

  return entries.every(
    ([category, form]) =>
      (PLURAL_CATEGORIES as readonly string[]).includes(category) &&
      typeof form === 'string'
  );
}

/**
 * Select a form for a category, falling back to `other` and then to the first
 * defined category in canonical order. Mirrors the PHP package.
 */
function selectPluralForm(
  forms: PluralForms,
  category: PluralCategory
): string | undefined {
  const selected = forms[category] ?? forms.other;

  if (selected !== undefined) return selected;

  for (const candidate of PLURAL_CATEGORIES) {
    const form = forms[candidate];

    if (form !== undefined) return form;
  }

  return undefined;
}

/**
 * Build the plural rules for a locale. Lingua's canonical locales use
 * underscores (`zh_Hant_TW`), while `Intl` requires BCP-47 hyphens. An unknown
 * locale falls back to English rules instead of throwing during render.
 */
function createPluralRules(locale: string): Intl.PluralRules {
  try {
    return new Intl.PluralRules(locale.replace(/_/g, '-'));
  } catch {
    return new Intl.PluralRules('en');
  }
}

/**
 * Escape regular-expression metacharacters so a placeholder key is matched
 * literally instead of being interpreted as a regex pattern.
 */
function escapeRegExp(value: string): string {
  return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * Uppercase the first Unicode code point, matching Laravel's `Str::ucfirst()`
 * behavior for placeholder keys and values.
 */
function uppercaseFirst(value: string): string {
  const [first = '', ...rest] = Array.from(value);
  return first.toUpperCase() + rest.join('');
}

/**
 * Insert a replacement value literally, without interpreting `$&`, `$'`,
 * backreferences, backslashes or other `String.prototype.replace`
 * replacement tokens.
 */
function literalReplacement(value: string): (match: string) => string {
  return () => value;
}

/**
 * Apply Laravel-style `:placeholder` replacements to a translation string,
 * including lowercase, ucfirst, and uppercase placeholder/value forms. Keys
 * are matched literally and values are inserted literally (no regex-metacharacter
 * interpretation, no replacement-token interpretation).
 */
export function applyReplacements(
  value: string,
  replacements?: Record<string, string | number>
): string {
  if (!replacements) return value;

  // Generate Laravel's :key, :Key, and :KEY forms with correspondingly cased
  // values. Sort every generated form longest-first so a longer placeholder
  // (e.g. :name_count / :NAME_COUNT) is replaced before any of its prefixes
  // (e.g. :name / :NAME).
  const variants = new Map<string, string>();
  for (const [key, rawValue] of Object.entries(replacements)) {
    const stringValue = String(rawValue);
    // Match Laravel's insertion order so an exact key takes precedence when
    // its generated case variants overlap (e.g. a key already in ucfirst case).
    variants.set(uppercaseFirst(key), uppercaseFirst(stringValue));
    variants.set(key.toUpperCase(), stringValue.toUpperCase());
    variants.set(key, stringValue);
  }

  return Array.from(variants.entries())
    .sort(([a], [b]) => b.length - a.length)
    .reduce(
      (str, [key, replacement]) =>
        str.replace(
          new RegExp(`:${escapeRegExp(key)}`, 'g'),
          literalReplacement(replacement)
        ),
      value
    );
}

/**
 * Detect a production build so diagnostics never add console noise there.
 */
function isProductionEnvironment(): boolean {
  return (
    typeof process !== 'undefined' &&
    typeof process.env !== 'undefined' &&
    process.env.NODE_ENV === 'production'
  );
}

/**
 * Hook return type for useTranslations. Pass the generated catalog type as the
 * generic parameter to get a typed `__`; the default keeps the untyped
 * `TranslateFunction` for existing consumers.
 */
export interface UseTranslationsReturn<Messages extends object | undefined = undefined> {
  /**
   * Translation function - uses Laravel's __ convention. When a generated catalog
   * type is supplied through the hook generic, string keys and their
   * placeholders are checked at compile time. Plural keys are rejected because
   * `__()` returns the key for them; use `choice()` instead.
   */
  __: Messages extends undefined
    ? TranslateFunction
    : TypedTranslateFunction<Extract<Messages, object>>;
  /**
   * Plural lookup using the active locale's plural rules. With a generated
   * catalog type, only plural keys are accepted and their non-count
   * placeholders are checked at compile time.
   */
  choice: Messages extends undefined
    ? ChoiceFunction
    : TypedChoiceFunction<Extract<Messages, object>>;
  /** Current locale */
  locale: string;
  /** List of supported locales */
  locales: string[];
  /** Text direction ('ltr' or 'rtl') */
  direction: 'ltr' | 'rtl';
  /** Whether current locale is RTL */
  isRtl: boolean;
  /** Locale-switch URL from the server, or /locale for older payloads. */
  localeSwitchEndpoint: string;
  /** Raw translations object */
  translations: Record<string, TranslationValue>;
}

/**
 * React hook for accessing Laravel Lingua translations in Inertia.js applications.
 * 
 * @example
 * ```tsx
 * function MyComponent() {
 *   const { __, choice, locale, locales, direction, isRtl } = useTranslations();
 *   
 *   return (
 *     <div dir={direction}>
 *       <h1>{__('messages.welcome')}</h1>
 *       <p>{__('messages.greeting', { name: 'John' })}</p>
 *       <p>{choice('messages.apples', 5)}</p>
 *     </div>
 *   );
 * }
 * ```
 *
 * Missing translation diagnostics are opt-in and independent from the PHP
 * package's diagnostics:
 *
 * ```tsx
 * useTranslations({
 *   warnOnMissing: true,
 *   onMissingTranslation: ({ key, locale }) => report(key, locale),
 * });
 * ```
 *
 * Applications that generate definitions with `php artisan lingua:types` can
 * opt into compile-time key and placeholder checks with the catalog generic:
 *
 * ```tsx
 * import type { TranslationMessages } from '@/lingua-types';
 *
 * const { __, choice } = useTranslations<TranslationMessages>();
 * ```
 */
export function useTranslations<Messages extends object | undefined = undefined>(
  options: UseTranslationsOptions = {}
): UseTranslationsReturn<Messages> {
  const { props } = usePage<{ lingua?: LinguaProps; [key: string]: unknown }>();
  const lingua = props.lingua;

  const locale = lingua?.locale ?? 'en';

  // Memoize translations to prevent unnecessary re-renders
  const translations = useMemo(
    () => lingua?.translations ?? {},
    [lingua?.translations]
  );

  // Plural rules follow the active locale, so a locale change selects new forms
  // without a stale memoized result.
  const pluralRules = useMemo(() => createPluralRules(locale), [locale]);

  // Keys already reported by this hook instance. The locale is part of the
  // signature, so a locale switch can report the same key again.
  const reported = useRef<Set<string>>(new Set());
  const diagnostics = useRef(options);
  diagnostics.current = options;

  const reportMissing = useCallback((key: string, activeLocale: string): void => {
    const signature = `${activeLocale}\u0000${key}`;

    if (reported.current.has(signature)) return;

    reported.current.add(signature);

    const { warnOnMissing = false, onMissingTranslation } = diagnostics.current;

    // Reports never include interpolation values.
    if (warnOnMissing && !isProductionEnvironment()) {
      console.warn(
        `Lingua: missing translation key "${key}" for locale "${activeLocale}".`
      );
    }

    onMissingTranslation?.({ key, locale: activeLocale });
  }, []);

  /**
   * Translation function that supports:
   * - Flat JSON keys containing dots (e.g., 'auth.login') matched as literal
   *   own-properties of the translations object
   * - Dot notation for nested keys (e.g., 'messages.welcome')
   * - Laravel-style :placeholder replacements
   * - Returns the key if the translation is missing or resolves to a non-string value
   *
   * Precedence: when both a literal dotted key and a nested path could match,
   * the exact (flat) key match wins. Nested-path traversal is only used as a
   * fallback when there is no exact match.
   */
  const __ = useCallback(
    (key: string, replacements?: Record<string, string | number>): string => {
      // Check for an exact (flat dotted) key match first so Laravel flat JSON
      // translation files stay compatible (e.g. { "auth.login": "Login" }). Only
      // fall back to dot-notation nested-path traversal for grouped PHP payloads
      // when there is no exact match.
      const value: unknown = resolveTranslation(translations, key);

      // Return the key if translation not found or not a string, reporting it
      // when diagnostics are enabled.
      if (typeof value !== 'string') {
        reportMissing(key, locale);

        return key;
      }

      // Apply Laravel-style :placeholder replacements
      if (replacements) {
        return applyReplacements(value, replacements);
      }

      return value;
    },
    [translations, locale, reportMissing]
  );

  /**
   * Plural lookup. The canonical definition is a map of CLDR plural categories
   * to strings, as produced by the PHP package for both translation drivers.
   * The active locale selects the category with `Intl.PluralRules`, and
   * `:count` is always available for replacement. A missing key, or a value
   * that is not a plural map, returns the key unchanged.
   */
  const choice = useCallback(
    (
      key: string,
      count: number,
      replacements?: Record<string, string | number>
    ): string => {
      const value = resolveTranslation(translations, key);

      if (!isPluralForms(value)) {
        reportMissing(key, locale);

        return key;
      }

      const form = selectPluralForm(value, pluralRules.select(count));

      if (form === undefined) {
        reportMissing(key, locale);

        return key;
      }

      return applyReplacements(form, { count, ...replacements });
    },
    [translations, locale, reportMissing, pluralRules]
  );

  return {
    __: __ as unknown as UseTranslationsReturn<Messages>['__'],
    choice: choice as unknown as UseTranslationsReturn<Messages>['choice'],
    locale,
    locales: lingua?.locales ?? ['en'],
    direction: lingua?.direction ?? 'ltr',
    isRtl: lingua?.isRtl ?? false,
    localeSwitchEndpoint: lingua?.localeSwitchEndpoint ?? '/locale',
    translations,
  };
}
