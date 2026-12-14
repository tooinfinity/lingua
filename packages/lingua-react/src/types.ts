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
  /** Display metadata for every supported locale, keyed by normalized locale code. */
  localeMetadata?: Record<string, LocaleMetadata>;
}

/**
 * Display metadata for a single supported locale. `displayName` and
 * `nativeName` default to the locale code when omitted from the backend
 * payload, and `direction` defaults to the direction derived from the
 * configured RTL locales, matching the payload's `direction` and `isRtl`.
 */
export interface LocaleMetadata {
  /** Label shown in locale selectors (defaults to the locale code). */
  displayName: string;
  /** Name in the locale's own script (defaults to the locale code). */
  nativeName: string;
  /** Text direction for the locale (`'ltr'` or `'rtl'`). */
  direction: 'ltr' | 'rtl';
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
 * A character that can appear in a Laravel `:placeholder` name. Placeholder
 * names are letters, digits, and underscores, so punctuation such as a space
 * or comma ends the name.
 */
type PlaceholderCharacter =
  | 'a' | 'b' | 'c' | 'd' | 'e' | 'f' | 'g' | 'h' | 'i' | 'j' | 'k' | 'l'
  | 'm' | 'n' | 'o' | 'p' | 'q' | 'r' | 's' | 't' | 'u' | 'v' | 'w' | 'x'
  | 'y' | 'z' | '0' | '1' | '2' | '3' | '4' | '5' | '6' | '7' | '8' | '9'
  | '_';

type IsPlaceholderCharacter<C extends string> = Lowercase<C> extends PlaceholderCharacter
  ? true
  : false;

/**
 * Collect the name after a colon, stopping at the first non-name character.
 */
type TakePlaceholderName<S extends string, Acc extends string = ''> = S extends `${infer Head}${infer Rest}`
  ? IsPlaceholderCharacter<Head> extends true
    ? TakePlaceholderName<Rest, `${Acc}${Head}`>
    : Acc
  : Acc;

/**
 * Drop a name that was already read and return the remainder of the message.
 */
type DropPlaceholderName<S extends string> = S extends `${infer Head}${infer Rest}`
  ? IsPlaceholderCharacter<Head> extends true
    ? DropPlaceholderName<Rest>
    : S
  : S;

/**
 * Infer the replacement names used by a literal message type. Laravel accepts
 * `:name`, `:Name`, and `:NAME` spellings for the same replacement, so every
 * spelling maps to its lowercase name. Messages without placeholders infer
 * `never`, which lets the typed translate helper omit the replacements argument.
 *
 * @example
 * TranslationPlaceholders<'Hello :name'> // 'name'
 * TranslationPlaceholders<':count apple' | ':count apples'> // 'count'
 */
export type TranslationPlaceholders<Message extends string> = Message extends `${string}:${infer Rest}`
  ? TakePlaceholderName<Rest> extends ''
    ? TranslationPlaceholders<Rest>
    : Lowercase<TakePlaceholderName<Rest>> | TranslationPlaceholders<DropPlaceholderName<Rest>>
  : never;

/**
 * Replacement values for a literal message type. Every inferred placeholder is
 * required, and an object literal with an unknown name is rejected.
 */
export type TranslateReplacements<Message extends string> = Record<
  TranslationPlaceholders<Message>,
  string | number
>;

/**
 * The full argument list for a typed translate call: no replacements argument
 * when the message has no placeholders, and a required one otherwise.
 */
export type TranslateArguments<Message extends string> = [TranslationPlaceholders<Message>] extends [never]
  ? []
  : [replacements: TranslateReplacements<Message>];

/**
 * Catalog keys whose value is a literal string. These are the keys `__()` can
 * return; plural entries are excluded because `__()` returns the key for them.
 */
export type MessageKeys<Messages extends object> = {
  [Key in keyof Messages]: Messages[Key] extends string ? Key : never;
}[keyof Messages] & string;

/**
 * Catalog keys whose value is a plural map. These are the keys `choice()`
 * accepts.
 */
export type PluralKeys<Messages extends object> = {
  [Key in keyof Messages]: Messages[Key] extends PluralForms ? Key : never;
}[keyof Messages] & string;

/**
 * Every literal form of a plural entry, used to infer its placeholders.
 */
type PluralMessageValues<Value> = Value extends Record<string, string>
  ? Value[keyof Value]
  : never;

/**
 * Replacement values for a plural entry, excluding `count` because `choice()`
 * always injects it.
 */
export type ChoiceReplacements<Value> = Record<
  Exclude<TranslationPlaceholders<PluralMessageValues<Value>>, 'count'>,
  string | number
>;

/**
 * The extra arguments for a typed `choice()` call: none when the plural forms
 * only use `:count`, and a required replacements object otherwise.
 */
export type ChoiceArguments<Value> = [
  Exclude<TranslationPlaceholders<PluralMessageValues<Value>>, 'count'>,
] extends [never]
  ? []
  : [replacements: ChoiceReplacements<Value>];

/**
 * Compile-time typed translate helper. `Messages` maps catalog keys to their
 * literal messages, for example the `TranslationMessages` interface generated
 * by `php artisan lingua:types`.
 *
 * @example
 * const { __ } = useTranslations<TranslationMessages>();
 * __('greeting', { name: 'Ada' }); // checked against the catalog
 */
export type TypedTranslateFunction<Messages extends object> = <
  Key extends MessageKeys<Messages>,
>(
  key: Key,
  ...args: TranslateArguments<Extract<Messages[Key], string>>
) => string;

/**
 * Compile-time typed plural helper. Only keys whose catalog value is a plural
 * map are accepted, and the replacement names come from the literal forms.
 * `:count` is always injected, so it is not part of the replacements type.
 */
export type TypedChoiceFunction<Messages extends object> = <
  Key extends PluralKeys<Messages>,
>(
  key: Key,
  count: number,
  ...args: ChoiceArguments<Messages[Key]>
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

