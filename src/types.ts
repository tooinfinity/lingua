/**
 * A recursive translation-message value.
 *
 * Leaves are strings - the value kind the PHP Lingua package actually emits
 * (they may contain Laravel `:placeholder` syntax). Internal nodes are objects
 * that group related messages under string keys. This mirrors the shared
 * Inertia payload contract and stays framework-neutral so a future Vue adapter
 * can reuse it.
 */
export interface TranslationMessageMap {
  [key: string]: TranslationValue;
}

export type TranslationValue = string | TranslationMessageMap;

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
 * Translation function type - uses Laravel's __ convention
 */
export type TranslateFunction = (key: string, replacements?: Record<string, string | number>) => string;

