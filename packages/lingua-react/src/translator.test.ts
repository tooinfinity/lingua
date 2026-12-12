import { describe, expect, it } from 'vitest';
import type { TranslationValue } from './types';
import { applyReplacements, createTranslator } from './translator';

const makeTranslations = (): Record<string, TranslationValue> => ({
  messages: {
    welcome: 'Welcome',
    greeting: 'Hello :name',
  },
  'auth.login': 'Login',
});

describe('standalone translator entry (@tooinfinity/lingua-react/translator)', () => {
  it('exports createTranslator and applyReplacements without importing React or Inertia', () => {
    expect(typeof createTranslator).toBe('function');
    expect(typeof applyReplacements).toBe('function');
  });

  it('looks up translations through the standalone entry', () => {
    const translator = createTranslator({
      locale: 'en',
      translations: makeTranslations(),
    });

    expect(translator.__('messages.welcome')).toBe('Welcome');
    expect(translator.__('auth.login')).toBe('Login');
    expect(translator.__('messages.greeting', { name: 'Ada' })).toBe(
      'Hello Ada'
    );
    expect(translator.__('messages.missing')).toBe('messages.missing');
  });

  it('resolves plural forms through the standalone entry', () => {
    const { choice } = createTranslator({
      locale: 'en',
      translations: {
        messages: { apples: { one: ':count apple', other: ':count apples' } },
      },
    });

    expect(choice('messages.apples', 1)).toBe('1 apple');
    expect(choice('messages.apples', 5)).toBe('5 apples');
    expect(choice('messages.missing', 5)).toBe('messages.missing');
  });

  it('applies Laravel-style replacements through applyReplacements', () => {
    expect(applyReplacements('Hello :name', { name: 'Ada' })).toBe('Hello Ada');
  });
});
