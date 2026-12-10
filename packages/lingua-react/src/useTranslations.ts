import { usePage } from '@inertiajs/react';
import { useCallback, useMemo } from 'react';
import type { LinguaProps, TranslateFunction, TranslationValue } from './types';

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
 * Hook return type for useTranslations
 */
export interface UseTranslationsReturn {
  /** Translation function - uses Laravel's __ convention */
  __: TranslateFunction;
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
 *   const { __, locale, locales, direction, isRtl } = useTranslations();
 *   
 *   return (
 *     <div dir={direction}>
 *       <h1>{__('messages.welcome')}</h1>
 *       <p>{__('messages.greeting', { name: 'John' })}</p>
 *     </div>
 *   );
 * }
 * ```
 */
export function useTranslations(): UseTranslationsReturn {
  const { props } = usePage<{ lingua?: LinguaProps; [key: string]: unknown }>();
  const lingua = props.lingua;

  // Memoize translations to prevent unnecessary re-renders
  const translations = useMemo(
    () => lingua?.translations ?? {},
    [lingua?.translations]
  );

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
      const value: unknown =
        Object.prototype.hasOwnProperty.call(translations, key)
          ? translations[key]
          : resolveNested(translations, key.split('.'));

      // Return the key if translation not found or not a string
      if (typeof value !== 'string') return key;

      // Apply Laravel-style :placeholder replacements
      if (replacements) {
        return applyReplacements(value, replacements);
      }

      return value;
    },
    [translations]
  );

  return {
    __,
    locale: lingua?.locale ?? 'en',
    locales: lingua?.locales ?? ['en'],
    direction: lingua?.direction ?? 'ltr',
    isRtl: lingua?.isRtl ?? false,
    localeSwitchEndpoint: lingua?.localeSwitchEndpoint ?? '/locale',
    translations,
  };
}
