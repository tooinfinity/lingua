import type {
  ChoiceFunction,
  PluralCategory,
  PluralForms,
  TranslateFunction,
  TranslationValue,
} from './types';

/**
 * Options for `createTranslator()`. Mirrors the relevant subset of the shared
 * Lingua Inertia payload: the active locale and the translations catalog.
 * A `LinguaProps` value is structurally compatible with this shape.
 */
export interface CreateTranslatorOptions {
  /** Active locale, used to select plural forms. */
  locale: string;
  /** Translation catalog emitted by Laravel Lingua. */
  translations: Record<string, TranslationValue>;
}

/**
 * Standalone, framework-independent translator returned by `createTranslator()`.
 * It can be used in ordinary TypeScript/JavaScript modules, tests, and SSR-safe
 * code without React hooks or a component lifecycle.
 */
export interface Translator {
  /**
   * Translation lookup using Laravel's `__` convention. Supports flat JSON
   * dotted keys and dot-notation nested paths, with exact flat-key precedence.
   * Returns the key when the translation is missing or resolves to a
   * non-string value.
   */
  __: TranslateFunction;
  /**
   * Plural lookup using the active locale's plural rules. Returns the key when
   * the key is missing or not a plural catalog.
   */
  choice: ChoiceFunction;
  /** Active locale. */
  locale: string;
  /** Raw translations object. */
  translations: Record<string, TranslationValue>;
}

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
 * locale falls back to English rules instead of throwing.
 */
export function createPluralRules(locale: string): Intl.PluralRules {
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
 * Apply Laravel-style `:placeholder` replacements to a translation string,
 * including lowercase, ucfirst, and uppercase placeholder/value forms. Keys
 * are matched literally and values are inserted literally (no regex-metacharacter
 * interpretation, no replacement-token interpretation).
 *
 * Interpolation is a single pass over the original string: every configured
 * placeholder form is matched in place (longest form first at each position)
 * and replaced with its literal value. Inserted text is never re-scanned, so
 * a replacement value that itself looks like a configured placeholder is
 * inserted literally and is not processed again by subsequent replacements.
 * The result does not depend on the order of replacement object keys.
 */
export function applyReplacements(
  value: string,
  replacements?: Record<string, string | number>
): string {
  if (!replacements) return value;

  // Build every Laravel case variant (:key, :Key, :KEY) for each replacement
  // key, then collapse collisions deterministically so the result never
  // depends on replacement-object insertion order. Candidate precedence, best
  // first: direct form, uppercase form, ucfirst form; an exact case match
  // (key === variant) beats a derived one; remaining ties break on the key
  // itself in code-unit order.
  type VariantCandidate = {
    value: string;
    rank: number;
    key: string;
    variant: string;
  };

  const isBetter = (c: VariantCandidate, e: VariantCandidate): boolean => {
    if (c.rank !== e.rank) return c.rank < e.rank;
    const cExact = c.key === c.variant;
    const eExact = e.key === e.variant;
    if (cExact !== eExact) return cExact;
    return c.key < e.key;
  };

  const variants = new Map<string, VariantCandidate>();
  const consider = (
    variant: string,
    value: string,
    rank: number,
    key: string
  ): void => {
    const candidate: VariantCandidate = { value, rank, key, variant };
    const existing = variants.get(variant);
    if (!existing || isBetter(candidate, existing)) {
      variants.set(variant, candidate);
    }
  };

  for (const [key, rawValue] of Object.entries(replacements)) {
    const stringValue = String(rawValue);
    consider(key, stringValue, 0, key);                                  // direct
    consider(
      key.toUpperCase(),
      stringValue.toUpperCase(),
      1,
      key
    ); // uppercase
    consider(
      uppercaseFirst(key),
      uppercaseFirst(stringValue),
      2,
      key
    ); // ucfirst
  }

  const entries = Array.from(variants.entries())
    .map(([variant, candidate]) => [variant, candidate.value] as [string, string])
    .sort(([a], [b]) => b.length - a.length);

  if (entries.length === 0) return value;

  // Single pass over the original string: match any configured placeholder
  // form (longest-first at each position) and insert each replacement value
  // literally. Inserted text is never re-scanned.
  const pattern = new RegExp(
    `:(${entries.map(([key]) => escapeRegExp(key)).join('|')})`,
    'g'
  );

  return value.replace(
    pattern,
    (_match, key) => variants.get(key)?.value ?? _match
  );
}

/**
 * The outcome of a translation lookup: the resolved string together with
 * whether the lookup succeeded. Separates "the key could not be resolved" from
 * "the resolved text happens to equal the key", so callers can report genuinely
 * missing keys without misclassifying valid translations whose text equals
 * their key.
 */
export interface TranslationLookupResult {
  /** The resolved translation, or the key itself when the lookup failed. */
  value: string;
  /** Whether the key resolved to a usable value in the catalog. */
  missing: boolean;
}

/**
 * Resolve a `__()` lookup. Returns the translated string (post-replacements)
 * when the key resolves to a string, otherwise the key itself with
 * `missing: true`.
 */
export function lookupString(
  translations: Record<string, TranslationValue>,
  key: string,
  replacements?: Record<string, string | number>
): TranslationLookupResult {
  const value = resolveTranslation(translations, key);

  if (typeof value !== 'string') {
    return { value: key, missing: true };
  }

  return {
    value: replacements ? applyReplacements(value, replacements) : value,
    missing: false,
  };
}

/**
 * Resolve a `choice()` lookup. Returns the selected plural form
 * (post-replacements) when the key resolves to a plural catalog and a form can
 * be selected, otherwise the key itself with `missing: true`.
 */
export function lookupChoice(
  translations: Record<string, TranslationValue>,
  key: string,
  count: number,
  replacements?: Record<string, string | number>,
  pluralRules: Intl.PluralRules = createPluralRules('en')
): TranslationLookupResult {
  const value = resolveTranslation(translations, key);

  if (!isPluralForms(value)) {
    return { value: key, missing: true };
  }

  const form = selectPluralForm(value, pluralRules.select(count));

  if (form === undefined) {
    return { value: key, missing: true };
  }

  return {
    value: applyReplacements(form, { count, ...replacements }),
    missing: false,
  };
}

/**
 * Create a framework-independent translator from a Lingua translation payload.
 *
 * @example
 * ```ts
 * import { createTranslator } from '@tooinfinity/lingua-react/translator';
 *
 * const translator = createTranslator({ locale, translations });
 * translator.__('welcome.title');
 * translator.__('greeting', { name: 'Ada' });
 * translator.choice('messages.apples', 5);
 * ```
 */
export function createTranslator(options: CreateTranslatorOptions): Translator {
  const { locale, translations } = options;
  const pluralRules = createPluralRules(locale);

  const __: TranslateFunction = (key, replacements) =>
    lookupString(translations, key, replacements).value;

  const choice: ChoiceFunction = (key, count, replacements) =>
    lookupChoice(translations, key, count, replacements, pluralRules).value;

  return { __, choice, locale, translations };
}
