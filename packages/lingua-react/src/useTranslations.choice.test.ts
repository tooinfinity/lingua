import { afterEach, describe, expect, it, vi } from 'vitest';
import { renderHook, cleanup } from '@testing-library/react';
import type { LinguaProps, TranslationValue } from './types';
import { useTranslations } from './useTranslations';
import { usePage } from '@inertiajs/react';
import pluralContractFixture from '../tests/fixtures/lingua-plural-contract.json';

const currentPage = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', () => {
  return {
    usePage: (vi.fn(() => ({ props: currentPage.props })) as unknown) as typeof usePage,
    __esModule: true,
  };
});

interface PluralContractCase {
  name: string;
  locale: string;
  key: string;
  count: number;
  translations: Record<string, TranslationValue>;
  replacements?: Record<string, string | number>;
  expected: string;
}

const pluralContractCases = (pluralContractFixture as unknown as {
  cases: PluralContractCase[];
}).cases;

const makeLingua = (
  locale: string,
  translations: Record<string, TranslationValue>
): LinguaProps => ({
  locale,
  locales: [locale],
  translations,
  direction: 'ltr',
  isRtl: false,
});

const renderWith = (
  locale: string,
  translations: Record<string, TranslationValue>
) => {
  currentPage.props = { lingua: makeLingua(locale, translations) };

  return renderHook(() => useTranslations());
};

describe('choice() against the shared plural contract', () => {
  it.each(pluralContractCases.map((testCase) => [testCase.name, testCase]))(
    'selects the same form as the PHP package: %s',
    (_name, testCase) => {
      const { result } = renderWith(testCase.locale, testCase.translations);

      expect(
        result.current.choice(testCase.key, testCase.count, testCase.replacements)
      ).toBe(testCase.expected);
    }
  );
});

describe('choice() behavior', () => {
  const apples: Record<string, TranslationValue> = {
    messages: {
      apples: { one: ':count apple', other: ':count apples' },
    },
  };

  it('uses the other form when the selected category is missing', () => {
    const { result } = renderWith('ru', {
      messages: { apples: { one: ':count apple' } },
    });

    expect(result.current.choice('messages.apples', 5)).toBe('5 apple');
  });

  it('returns the key for a missing key', () => {
    const { result } = renderWith('en', apples);

    expect(result.current.choice('messages.missing', 1)).toBe('messages.missing');
  });

  it('returns the key for a definition that is not a plural map', () => {
    const { result } = renderWith('en', {
      messages: { welcome: 'Welcome', list: ['one', 'other'] },
    });

    expect(result.current.choice('messages.welcome', 1)).toBe('messages.welcome');
    expect(result.current.choice('messages.list', 1)).toBe('messages.list');
  });

  it('reports a non-plural definition once per key and locale', () => {
    const onMissingTranslation = vi.fn();
    currentPage.props = {
      lingua: makeLingua('en', { messages: { welcome: 'Welcome' } }),
    };

    const { result } = renderHook(() =>
      useTranslations({ onMissingTranslation })
    );

    result.current.choice('messages.welcome', 1);
    result.current.choice('messages.welcome', 2);

    expect(onMissingTranslation).toHaveBeenCalledTimes(1);
    expect(onMissingTranslation).toHaveBeenCalledWith({
      key: 'messages.welcome',
      locale: 'en',
    });
  });

  it('keeps __() returning the key for a plural map', () => {
    const { result } = renderWith('en', apples);

    expect(result.current.__('messages.apples')).toBe('messages.apples');
  });

  it('reflects a locale change without a stale plural result', () => {
    const translations = {
      messages: {
        apples: { one: ':count pomme', other: ':count pommes' },
      },
    };
    const english: Record<string, TranslationValue> = {
      messages: { apples: { one: ':count apple', other: ':count apples' } },
    };

    currentPage.props = { lingua: makeLingua('en', english) };
    const { result, rerender } = renderHook(() => useTranslations());

    expect(result.current.choice('messages.apples', 1)).toBe('1 apple');

    currentPage.props = { lingua: makeLingua('fr', translations) };
    rerender();

    expect(result.current.locale).toBe('fr');
    expect(result.current.choice('messages.apples', 1)).toBe('1 pomme');
    expect(result.current.choice('messages.apples', 5)).toBe('5 pommes');
  });

  it('handles underscores in locale codes', () => {
    const { result } = renderWith('zh_Hant_TW', {
      messages: { apples: { other: ':count 個' } },
    });

    expect(result.current.choice('messages.apples', 2)).toBe('2 個');
  });

  it('falls back to English rules for an unknown locale', () => {
    const { result } = renderWith('!!bad locale!!', apples);

    expect(result.current.choice('messages.apples', 1)).toBe('1 apple');
  });

  it('works when the Lingua payload is absent', () => {
    currentPage.props = {};
    const { result } = renderHook(() => useTranslations());

    expect(result.current.choice('messages.apples', 1)).toBe('messages.apples');
  });

  afterEach(cleanup);
});
