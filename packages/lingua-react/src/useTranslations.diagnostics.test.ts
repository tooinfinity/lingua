import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest';
import { renderHook } from '@testing-library/react';
import type { LinguaProps } from './types';
import { useTranslations } from './useTranslations';
import { usePage } from '@inertiajs/react';

/**
 * Mutable stand-in for the Inertia page object returned by the mocked
 * `usePage`, mirroring the main hook test suite.
 */
const currentPage = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', () => {
  return {
    usePage: (vi.fn(() => ({ props: currentPage.props })) as unknown) as typeof usePage,
    __esModule: true,
  };
});

const makeLingua = (overrides: Partial<LinguaProps> = {}): LinguaProps => ({
  locale: 'en',
  locales: ['en', 'fr'],
  translations: {
    messages: {
      welcome: 'Welcome',
      greeting: 'Hello :name',
    },
    values: {
      number: 42,
    },
  },
  direction: 'ltr',
  isRtl: false,
  ...overrides,
});

const renderWithDiagnostics = (
  options: Parameters<typeof useTranslations>[0],
  lingua?: LinguaProps
) => {
  currentPage.props = lingua === undefined ? {} : { lingua };

  return renderHook(() => useTranslations(options));
};

describe('useTranslations missing translation diagnostics', () => {
  let warn: ReturnType<typeof vi.spyOn>;

  beforeEach(() => {
    currentPage.props = {};
    warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
  });

  afterEach(() => {
    warn.mockRestore();
    vi.unstubAllEnvs();
  });

  it('is disabled by default', () => {
    const { result } = renderWithDiagnostics(undefined, makeLingua());

    expect(result.current.__('messages.does-not-exist')).toBe(
      'messages.does-not-exist'
    );
    expect(warn).not.toHaveBeenCalled();
  });

  it('preserves the missing-key return behavior when diagnostics are enabled', () => {
    const { result } = renderWithDiagnostics({ warnOnMissing: true }, makeLingua());

    expect(result.current.__('pages.missing')).toBe('pages.missing');
    expect(warn).toHaveBeenCalledTimes(1);
  });

  it('warns with the missing key and active locale', () => {
    const { result } = renderWithDiagnostics(
      { warnOnMissing: true },
      makeLingua({ locale: 'fr' })
    );

    result.current.__('messages.does-not-exist');

    expect(warn).toHaveBeenCalledTimes(1);
    const message = String(warn.mock.calls[0][0]);
    expect(message).toContain('messages.does-not-exist');
    expect(message).toContain('fr');
  });

  it('never includes interpolation values in warnings', () => {
    const { result } = renderWithDiagnostics({ warnOnMissing: true }, makeLingua());

    result.current.__('messages.does-not-exist', { name: 'Secret Name' });

    expect(warn).toHaveBeenCalledTimes(1);
    expect(String(warn.mock.calls[0][0])).not.toContain('Secret Name');
  });

  it('warns once per key and locale', () => {
    const { result } = renderWithDiagnostics({ warnOnMissing: true }, makeLingua());

    result.current.__('messages.does-not-exist');
    result.current.__('messages.does-not-exist');
    result.current.__('messages.does-not-exist');

    expect(warn).toHaveBeenCalledTimes(1);
  });

  it('calls the callback once per unresolved key with key and locale', () => {
    const onMissingTranslation = vi.fn();
    const { result } = renderWithDiagnostics(
      { onMissingTranslation },
      makeLingua({ locale: 'ar' })
    );

    result.current.__('messages.does-not-exist');
    result.current.__('messages.does-not-exist');

    expect(onMissingTranslation).toHaveBeenCalledTimes(1);
    expect(onMissingTranslation).toHaveBeenCalledWith({
      key: 'messages.does-not-exist',
      locale: 'ar',
    });
    // The callback does not add console noise on its own.
    expect(warn).not.toHaveBeenCalled();
  });

  it('does not report keys that resolve to a string', () => {
    const onMissingTranslation = vi.fn();
    const { result } = renderWithDiagnostics(
      { warnOnMissing: true, onMissingTranslation },
      makeLingua()
    );

    expect(result.current.__('messages.welcome')).toBe('Welcome');
    expect(result.current.__('messages.greeting', { name: 'Jane' })).toBe(
      'Hello Jane'
    );
    expect(warn).not.toHaveBeenCalled();
    expect(onMissingTranslation).not.toHaveBeenCalled();
  });

  it('does not report a valid translation whose text equals its key', () => {
    const onMissingTranslation = vi.fn();
    const { result } = renderWithDiagnostics(
      { warnOnMissing: true, onMissingTranslation },
      makeLingua({ translations: { status: 'status' } })
    );

    expect(result.current.__('status')).toBe('status');
    expect(warn).not.toHaveBeenCalled();
    expect(onMissingTranslation).not.toHaveBeenCalled();
  });

  it('does not report a valid plural form whose text equals its key', () => {
    const onMissingTranslation = vi.fn();
    const { result } = renderWithDiagnostics(
      { warnOnMissing: true, onMissingTranslation },
      makeLingua({
        translations: {
          apples: { one: 'apples', other: 'apples' },
        },
      })
    );

    expect(result.current.choice('apples', 1)).toBe('apples');
    expect(result.current.choice('apples', 5)).toBe('apples');
    expect(warn).not.toHaveBeenCalled();
    expect(onMissingTranslation).not.toHaveBeenCalled();
  });

  it('reports non-string terminal values, matching the adapter fallback', () => {
    const onMissingTranslation = vi.fn();
    const { result } = renderWithDiagnostics(
      { onMissingTranslation },
      makeLingua()
    );

    expect(result.current.__('values.number')).toBe('values.number');
    expect(onMissingTranslation).toHaveBeenCalledWith({
      key: 'values.number',
      locale: 'en',
    });
  });

  it('reports the same key again after the locale changes', () => {
    const onMissingTranslation = vi.fn();
    const { result, rerender } = renderWithDiagnostics(
      { onMissingTranslation },
      makeLingua({ locale: 'en' })
    );

    result.current.__('messages.does-not-exist');

    currentPage.props = {
      lingua: makeLingua({
        locale: 'fr',
        translations: { messages: { welcome: 'Bienvenue' } },
      }),
    };
    rerender();

    result.current.__('messages.does-not-exist');

    expect(onMissingTranslation.mock.calls.map(([info]) => info)).toEqual([
      { key: 'messages.does-not-exist', locale: 'en' },
      { key: 'messages.does-not-exist', locale: 'fr' },
    ]);
  });

  it('does not warn in production builds but still calls the callback', () => {
    vi.stubEnv('NODE_ENV', 'production');

    const onMissingTranslation = vi.fn();
    const { result } = renderWithDiagnostics(
      { warnOnMissing: true, onMissingTranslation },
      makeLingua()
    );

    expect(result.current.__('messages.does-not-exist')).toBe(
      'messages.does-not-exist'
    );
    expect(warn).not.toHaveBeenCalled();
    expect(onMissingTranslation).toHaveBeenCalledWith({
      key: 'messages.does-not-exist',
      locale: 'en',
    });
  });
});
