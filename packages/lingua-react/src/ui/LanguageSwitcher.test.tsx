import { describe, expect, it, vi, beforeEach } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach } from 'vitest';
import type { LinguaProps } from '../types';
import { LanguageSwitcher } from './LanguageSwitcher';
import { router, usePage } from '@inertiajs/react';

/**
 * Mutable stand-in for the Inertia page object, mirroring the mocking
 * convention used by useTranslations.test.ts and useLocaleSwitcher.test.ts.
 */
const currentPage = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', () => {
  return {
    usePage: (vi.fn(() => ({ props: currentPage.props })) as unknown) as typeof usePage,
    router: {
      post: vi.fn(),
    } as unknown as typeof router,
    __esModule: true,
  };
});

/**
 * Radix's Select relies on a few DOM APIs happy-dom doesn't implement.
 * Stubbing them is the documented workaround for testing Radix components
 * outside a real browser.
 */
beforeEach(() => {
  Element.prototype.hasPointerCapture = vi.fn().mockReturnValue(false);
  Element.prototype.setPointerCapture = vi.fn();
  Element.prototype.releasePointerCapture = vi.fn();
  Element.prototype.scrollIntoView = vi.fn();
});

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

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
  localeSwitchEndpoint: '/locale',
  ...overrides,
});

const renderSwitcher = (lingua: LinguaProps, props: Parameters<typeof LanguageSwitcher>[0] = {}) => {
  currentPage.props = { lingua };
  return render(<LanguageSwitcher {...props} />);
};

describe('LanguageSwitcher', () => {
  it('renders a trigger showing the active locale display name', () => {
    renderSwitcher(makeLingua());

    expect(screen.getByRole('combobox', { name: 'Language' })).toBeDefined();
    expect(screen.getByText('English')).toBeDefined();
  });

  it('lists every supported locale, labeled by displayName by default', async () => {
    const user = userEvent.setup();
    renderSwitcher(makeLingua());

    await user.click(screen.getByRole('combobox', { name: 'Language' }));

    expect(await screen.findByRole('option', { name: 'English' })).toBeDefined();
    expect(screen.getByRole('option', { name: 'French' })).toBeDefined();
    expect(screen.getByRole('option', { name: 'Arabic' })).toBeDefined();
  });

  it('labels options by nativeName when labelBy="nativeName"', async () => {
    const user = userEvent.setup();
    renderSwitcher(makeLingua(), { labelBy: 'nativeName' });

    await user.click(screen.getByRole('combobox', { name: 'Language' }));

    expect(await screen.findByRole('option', { name: 'Français' })).toBeDefined();
    expect(screen.getByRole('option', { name: 'العربية' })).toBeDefined();
  });

  it('posts the selected locale to localeSwitchEndpoint', async () => {
    const user = userEvent.setup();
    renderSwitcher(makeLingua());

    await user.click(screen.getByRole('combobox', { name: 'Language' }));
    await user.click(await screen.findByRole('option', { name: 'French' }));

    expect(router.post).toHaveBeenCalledWith(
      '/locale',
      { locale: 'fr' },
      expect.objectContaining({ preserveScroll: true })
    );
  });

  it('falls back to the locale code when no metadata is provided for it', async () => {
    const user = userEvent.setup();
    renderSwitcher(makeLingua({ localeMetadata: {} }));

    await user.click(screen.getByRole('combobox', { name: 'Language' }));

    expect(await screen.findByRole('option', { name: 'fr' })).toBeDefined();
  });

  it('applies an accessible label override', () => {
    renderSwitcher(makeLingua(), { 'aria-label': 'Choisir la langue' });

    expect(screen.getByRole('combobox', { name: 'Choisir la langue' })).toBeDefined();
  });
});
