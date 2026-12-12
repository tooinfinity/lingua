import { describe, expect, it } from 'vitest';
import type { TranslationValue } from './types';
import { createTranslator } from './createTranslator';

const makeTranslations = (): Record<string, TranslationValue> => ({
  messages: {
    welcome: 'Welcome',
    greeting: 'Hello :name',
    repeated: ':name and :name',
    special: 'v: :ver.sion',
    dollars: 'val: :val',
  },
  nested: {
    deep: 'deep value',
    group: {
      deep: 'deep group value',
    },
  },
  values: {
    number: 42,
    boolean: false,
    nullable: null,
    list: ['first', 'second'],
    object: { enabled: true },
  },
  'auth.login': 'Login',
});

describe('createTranslator', () => {
  it('exposes the locale and the translations object', () => {
    const translations = makeTranslations();
    const translator = createTranslator({ locale: 'en', translations });

    expect(translator.locale).toBe('en');
    expect(translator.translations).toBe(translations);
  });

  describe('__() flat keys', () => {
    it('resolves a flat JSON dotted key as a literal own-property', () => {
      const { __ } = createTranslator({ locale: 'en', translations: makeTranslations() });

      expect(__('auth.login')).toBe('Login');
    });

    it('applies :placeholder replacements to a flat dotted key', () => {
      const { __ } = createTranslator({
        locale: 'en',
        translations: { 'auth.login': 'Welcome :name' },
      });

      expect(__('auth.login', { name: 'Jane' })).toBe('Welcome Jane');
    });

    it('returns the key when a flat dotted key is missing', () => {
      const { __ } = createTranslator({ locale: 'en', translations: makeTranslations() });

      expect(__('auth.does-not-exist')).toBe('auth.does-not-exist');
    });

    it('keeps resolving nested translation groups with dot notation', () => {
      const { __ } = createTranslator({ locale: 'en', translations: makeTranslations() });

      expect(__('messages.welcome')).toBe('Welcome');
      expect(__('nested.deep')).toBe('deep value');
    });
  });

  describe('__() nested keys', () => {
    it('looks up a nested translation with dot notation', () => {
      const { __ } = createTranslator({ locale: 'en', translations: makeTranslations() });

      expect(__('nested.deep')).toBe('deep value');
    });

    it('looks up a deeply nested translation', () => {
      const { __ } = createTranslator({ locale: 'en', translations: makeTranslations() });

      expect(__('nested.group.deep')).toBe('deep group value');
    });

    it('looks up a simple translation by key', () => {
      const { __ } = createTranslator({ locale: 'en', translations: makeTranslations() });

      expect(__('messages.welcome')).toBe('Welcome');
    });
  });

  describe('__() literal dotted keys', () => {
    it('gives the exact flat key precedence over a matching nested path', () => {
      const { __ } = createTranslator({
        locale: 'en',
        translations: {
          'auth.login': 'Flat value',
          auth: { login: 'Nested value' },
        },
      });

      expect(__('auth.login')).toBe('Flat value');
    });

    it('falls back to nested traversal when there is no exact flat match', () => {
      const { __ } = createTranslator({
        locale: 'en',
        translations: { auth: { login: 'Nested value' } },
      });

      expect(__('auth.login')).toBe('Nested value');
    });
  });

  describe('__() missing keys', () => {
    it('returns the key when the translation is missing', () => {
      const { __ } = createTranslator({ locale: 'en', translations: makeTranslations() });

      expect(__('messages.does-not-exist')).toBe('messages.does-not-exist');
      expect(__('pages.missing')).toBe('pages.missing');
    });

    it('returns the key when the catalog is empty', () => {
      const { __ } = createTranslator({ locale: 'en', translations: {} });

      expect(__('anything')).toBe('anything');
    });

    it('returns the key for supported non-string terminal values', () => {
      const { __ } = createTranslator({ locale: 'en', translations: makeTranslations() });

      expect(__('values.number')).toBe('values.number');
      expect(__('values.boolean')).toBe('values.boolean');
      expect(__('values.nullable')).toBe('values.nullable');
      expect(__('values.list')).toBe('values.list');
      expect(__('values.object')).toBe('values.object');
    });
  });

  describe('__() interpolation', () => {
    it('applies :placeholder replacements', () => {
      const { __ } = createTranslator({ locale: 'en', translations: makeTranslations() });

      expect(__('messages.greeting', { name: 'Jane' })).toBe('Hello Jane');
    });

    it('replaces repeated occurrences of the same placeholder', () => {
      const { __ } = createTranslator({ locale: 'en', translations: makeTranslations() });

      expect(__('messages.repeated', { name: 'Jane' })).toBe('Jane and Jane');
    });

    it('treats placeholder keys containing dots literally', () => {
      const { __ } = createTranslator({ locale: 'en', translations: makeTranslations() });

      expect(__('messages.special', { 'ver.sion': '1.3.0' })).toBe('v: 1.3.0');
    });

    it('inserts replacement values containing $ literally', () => {
      const { __ } = createTranslator({ locale: 'en', translations: makeTranslations() });

      expect(__('messages.dollars', { val: '$&' })).toBe('val: $&');
    });

    it('applies Laravel placeholder case variants', () => {
      const { __ } = createTranslator({
        locale: 'en',
        translations: { messages: { greeting: ':name / :Name / :NAME' } },
      });

      expect(__('messages.greeting', { name: 'jane' })).toBe('jane / Jane / JANE');
    });

    it('leaves the string unchanged when replacements is undefined', () => {
      const { __ } = createTranslator({ locale: 'en', translations: makeTranslations() });

      expect(__('messages.greeting')).toBe('Hello :name');
    });
  });

  describe('choice()', () => {
    it('selects the plural form for a count', () => {
      const { choice } = createTranslator({
        locale: 'en',
        translations: {
          messages: { apples: { one: ':count apple', other: ':count apples' } },
        },
      });

      expect(choice('messages.apples', 1)).toBe('1 apple');
      expect(choice('messages.apples', 5)).toBe('5 apples');
    });

    it('returns the key for a missing plural key', () => {
      const { choice } = createTranslator({ locale: 'en', translations: {} });

      expect(choice('messages.apples', 5)).toBe('messages.apples');
    });
  });
});
