import { usePage } from '@inertiajs/react';
import { useCallback, useMemo, useRef } from 'react';
import type {
  ChoiceFunction,
  LinguaProps,
  LocaleMetadata,
  TranslateFunction,
  TranslationValue,
  TypedChoiceFunction,
  TypedTranslateFunction,
  UseTranslationsOptions,
} from './types';
import {
  applyReplacements,
  createTranslator,
  createPluralRules,
  lookupChoice,
  lookupString,
  type Translator,
} from './createTranslator';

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
  /** Display metadata for every supported locale from the shared payload. */
  localeMetadata: Record<string, LocaleMetadata>;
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
 *
 * `useTranslations()` is backed by the same standalone translation engine as
 * [`createTranslator`](./createTranslator.ts), so lookups, interpolation, and
 * plural resolution behave identically inside and outside React components.
 */
export function useTranslations<Messages extends object | undefined = undefined>(
  options: UseTranslationsOptions = {}
): UseTranslationsReturn<Messages> {
  const { props } = usePage<{ lingua?: LinguaProps; [key: string]: unknown }>();
  const lingua = props.lingua;

  const locale = lingua?.locale ?? 'en';

  // The standalone translator owns key lookup, interpolation, and plural
  // resolution. It is recreated when the locale or translations payload changes.
  const translator = useMemo(
    () =>
      createTranslator({
        locale,
        translations: lingua?.translations ?? {},
      }),
    [locale, lingua?.translations]
  );

  // Plural rules for `choice()` lookups. Recreated when the locale changes so
  // the hook's missing-key diagnostics stay aligned with the active locale.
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
   *
   * Delegates to `createTranslator()`; the key itself is returned for
   * unresolved keys, which this hook treats as a diagnostic signal.
   */
  const __ = useCallback(
    (key: string, replacements?: Record<string, string | number>): string => {
      // `lookupString()` separates lookup success from the returned text, so a
      // valid translation whose text equals its key is not misclassified as
      // missing.
      const { value, missing } = lookupString(
        translator.translations,
        key,
        replacements
      );

      if (missing) reportMissing(key, locale);

      return value;
    },
    [translator, locale, reportMissing]
  );

  /**
   * Plural lookup. The canonical definition is a map of CLDR plural categories
   * to strings, as produced by the PHP package for both translation drivers.
   * Delegates to `createTranslator()`; the key itself is returned for
   * unresolved keys, which this hook treats as a diagnostic signal.
   */
  const choice = useCallback(
    (
      key: string,
      count: number,
      replacements?: Record<string, string | number>
    ): string => {
      // `lookupChoice()` separates lookup success from the returned text, so a
      // valid plural form whose text equals its key is not misclassified as
      // missing.
      const { value, missing } = lookupChoice(
        translator.translations,
        key,
        count,
        replacements,
        pluralRules
      );

      if (missing) reportMissing(key, locale);

      return value;
    },
    [translator, locale, pluralRules, reportMissing]
  );

  return {
    __: __ as unknown as UseTranslationsReturn<Messages>['__'],
    choice: choice as unknown as UseTranslationsReturn<Messages>['choice'],
    locale,
    locales: lingua?.locales ?? ['en'],
    direction: lingua?.direction ?? 'ltr',
    isRtl: lingua?.isRtl ?? false,
    localeSwitchEndpoint: lingua?.localeSwitchEndpoint ?? '/locale',
    localeMetadata: lingua?.localeMetadata ?? {},
    translations: translator.translations,
  };
}

export { applyReplacements };
