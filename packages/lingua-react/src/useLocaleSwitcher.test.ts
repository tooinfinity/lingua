import { describe, expect, it, vi, beforeEach } from 'vitest';
import { act, renderHook } from '@testing-library/react';
import type { LinguaProps } from './types';
import { useLocaleSwitcher } from './useLocaleSwitcher';
import { router, usePage } from '@inertiajs/react';

/**
 * Mutable stand-in for the Inertia page object returned by the mocked
 * `usePage`. Tests mutate it directly so `usePage` observes new props on
 * re-render without coupling the tests to the hook's internals.
 */
const currentPage = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

/**
 * Captures the `onFinish` callback from the most recent `router.post` call
 * so tests can resolve a visit without a real Inertia request.
 */
const lastVisit = vi.hoisted(() => ({
  onFinish: undefined as (() => void) | undefined,
}));

vi.mock('@inertiajs/react', () => {
  return {
    usePage: (vi.fn(() => ({ props: currentPage.props })) as unknown) as typeof usePage,
    router: {
      post: vi.fn((_url: string, _data: unknown, options?: { onFinish?: () => void }) => {
        lastVisit.onFinish = options?.onFinish;
      }),
    } as unknown as typeof router,
    __esModule: true,
  };
});

const renderLocaleSwitcher = (pageProps: Record<string, unknown>) => {
  currentPage.props = pageProps;
  return renderHook(() => useLocaleSwitcher());
};

const makeLingua = (overrides: Partial<LinguaProps> = {}): LinguaProps => ({
  locale: 'en',
  locales: ['en', 'fr', 'ar'],
  translations: {},
  direction: 'ltr',
  isRtl: false,
  localeMetadata: {
    en: { displayName: 'English', nativeName: 'English', direction: 'ltr' },
    fr: { displayName: 'French', nativeName: 'Français', direction: 'ltr' },
    ar: { displayName: 'Arabic', nativeName: 'العربية', direction: 'rtl' },
  },
  ...overrides,
});

beforeEach(() => {
  vi.clearAllMocks();
  lastVisit.onFinish = undefined;
});

describe('useLocaleSwitcher', () => {
  it('exposes locale, locales, and localeMetadata from the shared payload', () => {
    const { result } = renderLocaleSwitcher({ lingua: makeLingua() });

    expect(result.current.locale).toBe('en');
    expect(result.current.locales).toEqual(['en', 'fr', 'ar']);
    expect(result.current.localeMetadata.fr?.displayName).toBe('French');
    expect(result.current.direction).toBe('ltr');
    expect(result.current.isRtl).toBe(false);
    expect(result.current.isSwitching).toBe(false);
  });

  it('falls back to defaults when no lingua payload is present', () => {
    const { result } = renderLocaleSwitcher({});

    expect(result.current.locale).toBe('en');
    expect(result.current.locales).toEqual(['en']);
    expect(result.current.localeMetadata).toEqual({});
    expect(result.current.direction).toBe('ltr');
    expect(result.current.isRtl).toBe(false);
  });

  it('posts the new locale to the configured localeSwitchEndpoint', () => {
    const { result } = renderLocaleSwitcher({
      lingua: makeLingua({ localeSwitchEndpoint: '/switch-locale' }),
    });

    act(() => {
      result.current.setLocale('fr');
    });

    expect(router.post).toHaveBeenCalledTimes(1);
    expect(router.post).toHaveBeenCalledWith(
      '/switch-locale',
      { locale: 'fr' },
      expect.objectContaining({ preserveScroll: true })
    );
  });

  it('falls back to /locale when no endpoint is in the payload', () => {
    const { result } = renderLocaleSwitcher({ lingua: makeLingua({ localeSwitchEndpoint: undefined }) });

    act(() => {
      result.current.setLocale('fr');
    });

    expect(router.post).toHaveBeenCalledWith('/locale', { locale: 'fr' }, expect.anything());
  });

  it('is a no-op when setLocale is called with the already-active locale', () => {
    const { result } = renderLocaleSwitcher({ lingua: makeLingua({ locale: 'en' }) });

    act(() => {
      result.current.setLocale('en');
    });

    expect(router.post).not.toHaveBeenCalled();
  });

  it('tracks isSwitching for the duration of the visit', () => {
    const { result, rerender } = renderLocaleSwitcher({ lingua: makeLingua() });

    act(() => {
      result.current.setLocale('fr');
    });

    expect(result.current.isSwitching).toBe(true);

    act(() => {
      lastVisit.onFinish?.();
    });

    expect(result.current.isSwitching).toBe(false);

    // Re-rendering with the same props should not resurrect a stale switching state.
    rerender();
    expect(result.current.isSwitching).toBe(false);
  });
});
