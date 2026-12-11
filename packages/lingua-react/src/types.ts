/**
 * A recursive JSON-compatible translation value emitted in the shared Inertia
 * payload. Values may be strings, numbers, booleans, null, lists, or objects
 * grouping related messages under string keys. The `__` helper returns only
 * string leaves; inspect `translations` directly to consume other values.
 * This mirrors the framework-neutral payload contract so other adapters can
 * reuse it.
 */
export interface TranslationMessageMap {
  [key: string]: TranslationValue;
}

export type TranslationValue =
  | string
  | number
  | boolean
  | null
  | TranslationValue[]
  | TranslationMessageMap;

/**
 * The lingua data structure shared via Inertia props
 */
export interface LinguaProps {
  locale: string;
  locales: string[];
  translations: Record<string, TranslationValue>;
  direction: 'ltr' | 'rtl';
  isRtl: boolean;
  /** URL for POSTing a locale change; optional for compatibility with older core payloads. */
  localeSwitchEndpoint?: string;
}

/**
 * The wrapper structure for Inertia page props
 */
export interface LinguaPageProps {
  lingua: LinguaProps;
  [key: string]: unknown;
}

/**
 * String translation lookup using Laravel's `__` convention. Missing keys and
 * values that resolve to a non-string terminal value return the key unchanged.
 */
export type TranslateFunction = (key: string, replacements?: Record<string, string | number>) => string;

/**
 * The CLDR plural categories the PHP package uses for plural catalogs. The
 * selection itself follows the active locale's plural rules and is produced by
 * `Intl.PluralRules`, which returns these exact category names.
 */
export type PluralCategory = 'zero' | 'one' | 'two' | 'few' | 'many' | 'other';

/**
 * The canonical plural catalog form shared with the PHP package: a map of
 * CLDR plural categories to message strings. A definition may omit categories,
 * for example `{ one: ':count apple', other: ':count apples' }`.
 */
export type PluralForms = Partial<Record<PluralCategory, string>>;

/**
 * Plural lookup using the active locale's plural rules. The count is selected
 * through `Intl.PluralRules`, `:count` is always available for replacement,
 * and a missing or invalid key returns the key unchanged.
 */
export type ChoiceFunction = (
  key: string,
  count: number,
  replacements?: Record<string, string | number>
) => string;

/**
 * A translation key that `__()` could not resolve to a string. Interpolation
 * values are never part of a report.
 */
export interface MissingTranslationInfo {
  /** The unresolved key, exactly as passed to `__()`. */
  key: string;
  /** The active locale in the Lingua payload when the key was resolved. */
  locale: string;
}

/**
 * Opt-in missing translation diagnostics for `useTranslations()`. Both options
 * default to off, so existing behavior is unchanged.
 */
export interface UseTranslationsOptions {
  /**
   * Emit a `console.warn` for each unresolved key outside production builds.
   * Defaults to `false`.
   */
  warnOnMissing?: boolean;
  /**
   * Called once per unresolved key and locale, with no console output.
   * Defaults to no callback.
   */
  onMissingTranslation?: (info: MissingTranslationInfo) => void;
}

