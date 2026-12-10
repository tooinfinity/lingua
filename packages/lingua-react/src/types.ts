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

