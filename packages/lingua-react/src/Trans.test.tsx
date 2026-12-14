import { describe, expect, it, vi, afterEach } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';
import { Children, cloneElement, isValidElement, type ReactElement, type ReactNode } from 'react';
import type { LinguaProps } from '../types';
import { Trans } from './Trans';

/**
 * Mutable stand-in for the Inertia page object, mirroring the mocking
 * convention used by useTranslations.test.ts and LanguageSwitcher.test.tsx.
 */
const currentPage = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', () => {
  return {
    usePage: (vi.fn(() => ({ props: currentPage.props })) as unknown) as never,
    __esModule: true,
  };
});

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

const makeLingua = (overrides: Partial<LinguaProps> = {}): LinguaProps => ({
  locale: 'en',
  locales: ['en', 'fr'],
  translations: {
    'terms.accept': 'I accept the <terms>terms and conditions</terms>.',
    'terms.multi': 'Read the <terms>terms</terms> and the <strong>fine print</strong>.',
    'terms.repeat': 'Say <emphasis>hello</emphasis> and <emphasis>hello</emphasis> again.',
    'terms.nested': 'Visit <a><strong>the site</strong></a> now.',
    'terms.fr': "J'accepte les <terms>conditions</terms>.",
    'terms.cta': 'Click <cta>here</cta>.',
    'terms.partial': 'Visit <unknown><strong>our website</strong></unknown>.',
    'terms.deep': '<strong>Outer <strong>inner</strong> text</strong>.',
  },
  direction: 'ltr',
  isRtl: false,
  ...overrides,
});

const renderTrans = (
  props: Parameters<typeof Trans>[0],
  lingua: LinguaProps = makeLingua(),
) => {
  currentPage.props = { lingua };
  return render(<Trans {...props} />);
};

describe('Trans', () => {
  it('renders a component placeholder with the translated inner text', () => {
    renderTrans({
      i18nKey: 'terms.accept',
      components: { terms: <a href="/terms" /> },
    });

    const link = screen.getByRole('link', { name: 'terms and conditions' });
    expect(link.getAttribute('href')).toBe('/terms');
    expect(screen.getByText(/I accept the/)).toBeDefined();
    expect(screen.getByText(/\.$/)).toBeDefined();
  });

  it('does not use dangerouslySetInnerHTML', () => {
    renderTrans({
      i18nKey: 'terms.accept',
      components: { terms: <a href="/terms" /> },
    });

    const link = screen.getByRole('link', { name: 'terms and conditions' });
    expect(link.innerHTML).toBe('terms and conditions');
  });

  it('supports multiple distinct components', () => {
    renderTrans({
      i18nKey: 'terms.multi',
      components: {
        terms: <a href="/terms" />,
        strong: <strong />,
      },
    });

    const termsLink = screen.getByRole('link', { name: 'terms' });
    expect(termsLink.getAttribute('href')).toBe('/terms');
    expect(screen.getByText(/Read the/)).toBeDefined();
    expect(screen.getByText(/ and the /)).toBeDefined();
    expect(screen.getByText('fine print')).toBeDefined();
    expect(screen.getByText(/\.$/)).toBeDefined();
  });

  it('clones a fresh element for each repeated placeholder', () => {
    renderTrans({
      i18nKey: 'terms.repeat',
      components: { emphasis: <em /> },
    });

    const emphasisElements = screen.getAllByRole('emphasis');
    expect(emphasisElements).toHaveLength(2);
    emphasisElements.forEach((el) => {
      expect(el.textContent).toBe('hello');
    });
  });

  it('renders nested component placeholders', () => {
    renderTrans({
      i18nKey: 'terms.nested',
      components: {
        a: <a href="/site" />,
        strong: <strong />,
      },
    });

    const link = screen.getByRole('link', { name: 'the site' });
    expect(link.getAttribute('href')).toBe('/site');
    expect(link.querySelector('strong')).toBeDefined();
  });

  it('renders nested placeholders of the same tag name', () => {
    renderTrans({
      i18nKey: 'terms.deep',
      components: { strong: <strong /> },
    });

    // Both nested spans render as <strong> elements.
    const outer = screen.getByText(/Outer/);
    expect(outer.tagName).toBe('STRONG');

    // The innermost <strong> contains exactly "inner".
    const inner = screen.getByText('inner');
    expect(inner.tagName).toBe('STRONG');

    // The outer <strong> wraps the inner one plus surrounding text.
    expect(outer.contains(inner)).toBe(true);
  });

  it('renders inner text as plain text when a component is missing', () => {
    renderTrans({
      i18nKey: 'terms.accept',
      components: {},
    });

    expect(screen.getByText(/terms and conditions/)).toBeDefined();
    expect(screen.queryByRole('link')).toBeNull();
  });

  it('follows the existing missing-key behavior', () => {
    renderTrans({
      i18nKey: 'messages.missing',
      components: { terms: <a href="/terms" /> },
    });

    expect(screen.getByText('messages.missing')).toBeDefined();
  });

  it('applies :placeholder replacements alongside components', () => {
    const lingua = makeLingua({
      translations: {
        ...makeLingua().translations,
        'terms.user': 'Welcome <terms>user</terms>, :name.',
      },
    });
    renderTrans(
      {
        i18nKey: 'terms.user',
        components: { terms: <a href="/u" /> },
        replacements: { name: 'Ada' },
      },
      lingua,
    );

    expect(screen.getByText(/Welcome /)).toBeDefined();
    const link = screen.getByRole('link', { name: 'user' });
    expect(link.getAttribute('href')).toBe('/u');
    expect(screen.getByText(/, Ada\./)).toBeDefined();
  });

  it('re-renders the translated text when the locale changes', () => {
    const en = makeLingua({ locale: 'en', translations: {} });
    const fr = makeLingua({ locale: 'fr', translations: { 'terms.fr': "J'accepte les <terms>conditions</terms>." } });

    const { rerender } = renderTrans(
      { i18nKey: 'terms.fr', components: { terms: <a href="/terms" /> } },
      en,
    );
    // The English payload has no translation, so the key is rendered as text.
    expect(screen.getByText('terms.fr')).toBeDefined();

    currentPage.props = { lingua: fr };
    rerender(<Trans i18nKey="terms.fr" components={{ terms: <a href="/terms" /> }} />);
    expect(screen.getByText(/J'accepte les/)).toBeDefined();
    const link = screen.getByRole('link', { name: 'conditions' });
    expect(link.getAttribute('href')).toBe('/terms');
  });

  it('injects translated text onto the innermost element for asChild-style wrappers', () => {
    // A minimal stand-in for Radix Slot / shadcn/ui asChild: it clones its
    // single element child and merges its own props onto that child, rendering
    // no wrapper element of its own. No @radix-ui/react-slot dependency is
    // added just to exercise this.
    function AsChildWrapper({
      children,
      asChild,
      ...props
    }: { children: ReactNode; asChild?: boolean; [key: string]: unknown }) {
      const child = Children.toArray(children).filter(isValidElement)[0];
      if (!child) return null;
      if (asChild) {
        return cloneElement(child as ReactElement, props);
      }
      return <>{child}</>;
    }

    const handleClick = vi.fn();

    renderTrans({
      i18nKey: 'terms.cta',
      components: {
        cta: (
          <AsChildWrapper asChild className="btn" onClick={handleClick}>
            <a href="/pricing" />
          </AsChildWrapper>
        ),
      },
    });

    // No wrapper element is rendered; the inner <a> receives the wrapper's
    // props (Slot/asChild prop forwarding) plus the translated text.
    const link = screen.getByRole('link', { name: 'here' });
    expect(link.getAttribute('href')).toBe('/pricing');
    expect(link.innerHTML).toBe('here');
    expect(link.getAttribute('class')).toBe('btn');

    // Event handlers attached by the wrapper are forwarded to the inner element.
    link.click();
    expect(handleClick).toHaveBeenCalledTimes(1);
  });

  it('still processes nested placeholders when an outer component is missing', () => {
    const lingua = makeLingua({
      translations: {
        ...makeLingua().translations,
        'terms.partial': 'Visit <unknown><strong>our website</strong></unknown>.',
      },
    });
    renderTrans(
      {
        i18nKey: 'terms.partial',
        components: { strong: <strong /> },
      },
      lingua,
    );

    // The unknown outer component renders no wrapper, but the registered
    // <strong> inside is still rendered as a React element.
    const strongText = screen.getByText('our website');
    expect(strongText.closest('strong')).toBeDefined();
    expect(screen.queryByTestId('unknown-wrapper')).toBeNull();
  });
});
