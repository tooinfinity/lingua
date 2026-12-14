// Hooks
export { useTranslations } from './useTranslations';
export type { UseTranslationsReturn } from './useTranslations';
export { useLocaleSwitcher } from './useLocaleSwitcher';
export type { UseLocaleSwitcherReturn } from './useLocaleSwitcher';

// Standalone translator (framework-independent)
export { applyReplacements, createTranslator } from './createTranslator';
export type { CreateTranslatorOptions, Translator } from './createTranslator';

// Types
export type {
  ChoiceArguments,
  ChoiceFunction,
  ChoiceReplacements,
  LinguaProps,
  LinguaPageProps,
  LocaleMetadata,
  MissingTranslationInfo,
  MessageKeys,
  PluralCategory,
  PluralForms,
  PluralKeys,
  TranslateArguments,
  TranslateFunction,
  TranslateReplacements,
  TranslationPlaceholders,
  TranslationValue,
  TypedChoiceFunction,
  TypedTranslateFunction,
  UseTranslationsOptions,
} from './types';
