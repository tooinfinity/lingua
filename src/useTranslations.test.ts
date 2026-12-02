import { describe, expect, it, vi, beforeEach } from 'vitest';
import { renderHook } from '@testing-library/react';
import type { LinguaProps, TranslationValue } from './types';
import { applyReplacements, useTranslations } from './useTranslations';
import { usePage } from '@inertiajs/react';

/**
 * Mutable stand-in for the Inertia page object returned by the mocked
 * `usePage`. Tests mutate it directly so `usePage` observes new props on
 * re-render without coupling the tests to the hook's internals.
 */
const currentPage = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', () => {
  return {
    // `usePage` always returns a page object with a `props` property.
    usePage: (vi.fn(() => ({ props: currentPage.props })) as unknown) as typeof usePage,
    __esModule: true,
  };
});

/**
 * Render the hook with the given Inertia page props.
 */
const renderHookWith = (pageProps: Record<string, unknown>) => {
  currentPage.props = pageProps;
  return renderHook(() => useTranslations());
};

/**
 * Build a Lingua payload matching the documented PHP-to-Inertia contract.
 */
const makeLingua = (overrides: Partial<LinguaProps> = {}): LinguaProps => ({
  locale: 'en',
  locales: ['en', 'fr', 'ar'],
  translations: {
    messages: {
      welcome: 'Welcome',
      greeting: 'Hello :name',
      repeated: ':name and :name',
      special: 'v: :ver.sion',
      dollars: 'val: :val',
    },
    nested: {
      deep: 'deep value',
    },
  },
  direction: 'ltr',
  isRtl: false,
  ...overrides,
});

const linguaPageProps = (lingua?: LinguaProps): Record<string, unknown> =>
  lingua === undefined ? {} : { lingua };

describe('applyReplacements (literal-safe placeholder interpolation)', () => {
  it('replaces a basic :name placeholder', () => {
    expect(applyReplacements('Hello :name', { name: 'Jane' })).toBe('Hello Jane');
  });

  it('replaces multiple occurrences of the same placeholder', () => {
    expect(applyReplacements(':name and :name', { name: 'Jane' })).toBe(
      'Jane and Jane'
    );
  });

  it('replaces multiple different placeholders', () => {
    expect(
      applyReplacements(':greeting, :name!', { greeting: 'Hi', name: 'Jane' })
    ).toBe('Hi, Jane!');
  });

  it('leaves the string unchanged when replacements is undefined', () => {
    expect(applyReplacements('Hello :name')).toBe('Hello :name');
  });

  it('leaves the string unchanged when replacements is empty', () => {
    expect(applyReplacements('Hello :name', {})).toBe('Hello :name');
  });

  it('leaves missing placeholders (not present in the string) unchanged', () => {
    expect(applyReplacements('Hello :name', { missing: 'x' })).toBe('Hello :name');
  });

  it('stringifies numeric replacement values consistently', () => {
    expect(applyReplacements('count: :n', { n: 5 })).toBe('count: 5');
    expect(applyReplacements('count: :n', { n: 0 })).toBe('count: 0');
    expect(applyReplacements('price: :p', { p: 9.99 })).toBe('price: 9.99');
    expect(applyReplacements('neg: :n', { n: -3 })).toBe('neg: -3');
  });

  it('treats placeholder keys with regex metacharacters literally', () => {
    const key = 'na.me';
    expect(applyReplacements('hi :na.me', { [key]: 'Jane' })).toBe('hi Jane');
  });

  it('treats placeholder keys containing dots literally', () => {
    expect(applyReplacements('v: :ver.sion', { 'ver.sion': '1.3.0' })).toBe(
      'v: 1.3.0'
    );
  });

  it('treats placeholder keys containing regex operators literally', () => {
    expect(applyReplacements('x: :a*b', { 'a*b': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :a+b', { 'a+b': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :a?b', { 'a?b': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :[abc]', { '[abc]': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :(group)', { '(group)': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :{n}', { '{n}': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :|', { '|': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :^', { '^': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :$', { '$': 'z' })).toBe('x: z');
  });

  it('inserts replacement values containing $ literally (no replacement-token interpretation)', () => {
    expect(applyReplacements('v: :val', { val: '$&' })).toBe('v: $&');
    expect(applyReplacements('v: :val', { val: "$'" })).toBe("v: $'");
    expect(applyReplacements('v: :val', { val: '$`' })).toBe("v: $`");
    expect(applyReplacements('v: :val', { val: '$$' })).toBe('v: $$');
    expect(applyReplacements('v: :val', { val: '$1' })).toBe('v: $1');
    expect(applyReplacements('v: :val', { val: '$_' })).toBe('v: $_');
  });

  it('inserts replacement values containing backslashes literally', () => {
    expect(applyReplacements('p: :path', { path: 'C:\\Users\\x' })).toBe(
      'p: C:\\Users\\x'
    );
    expect(applyReplacements('re: :re', { re: '\\d+' })).toBe('re: \\d+');
  });

  it('inserts replacement values containing dollar signs and backslashes together literally', () => {
    expect(applyReplacements('v: :val', { val: '$1\\$2' })).toBe('v: $1\\$2');
  });

  it('does not interpret replacement tokens even when the placeholder appears multiple times', () => {
    expect(applyReplacements(':val :val', { val: '$&' })).toBe('$& $&');
  });

  it('replaces a longer prefix-collision placeholder before its shorter prefix', () => {
    expect(
      applyReplacements(':name and :name_count', { name: 'Jane', name_count: 3 })
    ).toBe('Jane and 3');
    expect(
      applyReplacements(':name_count and :name', { name_count: 3, name: 'Jane' })
    ).toBe('3 and Jane');
  });

  it('is insensitive to replacement object key order for prefix collisions', () => {
    expect(
      applyReplacements(':name_count and :name', { name: 'Jane', name_count: 3 })
    ).toBe('3 and Jane');
    expect(
      applyReplacements(':name and :name_count', { name_count: 3, name: 'Jane' })
    ).toBe('Jane and 3');
  });

  it('does not let a replacement value resurrect a shorter placeholder', () => {
    expect(
      applyReplacements(':name_count', { name: 'Jane', name_count: 3 })
    ).toBe('3');
    expect(
      applyReplacements(':name', { name: 'Jane', name_count: 3 })
    ).toBe('Jane');
  });
});

describe('useTranslations', () => {
  beforeEach(() => {
    currentPage.props = {};
  });

  describe('with complete Lingua page props', () => {
    it('looks up a simple translation by key', () => {
      const { result } = renderHookWith(linguaPageProps(makeLingua()));
      expect(result.current.__('messages.welcome')).toBe('Welcome');
    });

    it('looks up a nested translation with dot notation', () => {
      const { result } = renderHookWith(linguaPageProps(makeLingua()));
      expect(result.current.__('nested.deep')).toBe('deep value');
    });

    it('exposes locale information from the payload', () => {
      const { result } = renderHookWith(
        linguaPageProps(makeLingua({ locale: 'ar', direction: 'rtl', isRtl: true }))
      );
      expect(result.current.locale).toBe('ar');
      expect(result.current.locales).toEqual(['en', 'fr', 'ar']);
      expect(result.current.direction).toBe('rtl');
      expect(result.current.isRtl).toBe(true);
    });

    it('exposes the raw translations object', () => {
      const lingua = makeLingua();
      const { result } = renderHookWith(linguaPageProps(lingua));
      expect(result.current.translations).toBe(lingua.translations);
    });

    it('applies :placeholder replacements through __', () => {
      const { result } = renderHookWith(linguaPageProps(makeLingua()));
      expect(result.current.__('messages.greeting', { name: 'Jane' })).toBe(
        'Hello Jane'
      );
    });

    it('replaces repeated occurrences of the same placeholder', () => {
      const { result } = renderHookWith(linguaPageProps(makeLingua()));
      expect(result.current.__('messages.repeated', { name: 'Jane' })).toBe(
        'Jane and Jane'
      );
    });

    it('treats placeholder keys containing dots literally', () => {
      const { result } = renderHookWith(
        linguaPageProps(
          makeLingua({ translations: { messages: { special: 'v: :ver.sion' } } })
        )
      );
      expect(result.current.__('messages.special', { 'ver.sion': '1.3.0' })).toBe(
        'v: 1.3.0'
      );
    });

    it('inserts replacement values containing $ literally', () => {
      const { result } = renderHookWith(
        linguaPageProps(
          makeLingua({ translations: { messages: { dollars: 'val: :val' } } })
        )
      );
      expect(result.current.__('messages.dollars', { val: '$&' })).toBe('val: $&');
    });

    it('returns the key when the translation is missing (adapter fallback)', () => {
      const { result } = renderHookWith(linguaPageProps(makeLingua()));
      expect(result.current.__('messages.does-not-exist')).toBe(
        'messages.does-not-exist'
      );
      expect(result.current.__('pages.missing')).toBe('pages.missing');
    });

    it('returns the key when the resolved value is not a string', () => {
      // Inertia page props arrive as `unknown`, so a non-conforming leaf can
      // reach the hook at the boundary even though the type contract forbids
      // it. The hook stays defensive and falls back to the key.
      const { result } = renderHookWith(
        linguaPageProps(
          makeLingua({
            translations: {
              messages: { welcome: 'Welcome' },
              objects: { config: { enabled: true } } as unknown as TranslationValue,
            },
          })
        )
      );
      expect(result.current.__('objects.config')).toBe('objects.config');
    });
  });

  describe('with flat JSON keys containing dots', () => {
    it('resolves a flat JSON dotted key as a literal own-property', () => {
      const { result } = renderHookWith(
        linguaPageProps(
          makeLingua({ translations: { 'auth.login': 'Login' } })
        )
      );
      expect(result.current.__('auth.login')).toBe('Login');
    });

    it('keeps resolving nested translation groups with dot notation', () => {
      const { result } = renderHookWith(linguaPageProps(makeLingua()));
      expect(result.current.__('messages.welcome')).toBe('Welcome');
      expect(result.current.__('nested.deep')).toBe('deep value');
    });

    it('gives the exact flat key precedence over a matching nested path', () => {
      const { result } = renderHookWith(
        linguaPageProps(
          makeLingua({
            translations: {
              'auth.login': 'Flat value',
              auth: { login: 'Nested value' },
            },
          })
        )
      );
      expect(result.current.__('auth.login')).toBe('Flat value');
    });

    it('falls back to nested traversal when there is no exact flat match', () => {
      const { result } = renderHookWith(
        linguaPageProps(
          makeLingua({ translations: { auth: { login: 'Nested value' } } })
        )
      );
      expect(result.current.__('auth.login')).toBe('Nested value');
    });

    it('applies :placeholder replacements to a flat dotted key', () => {
      const { result } = renderHookWith(
        linguaPageProps(
          makeLingua({ translations: { 'auth.login': 'Welcome :name' } })
        )
      );
      expect(result.current.__('auth.login', { name: 'Jane' })).toBe(
        'Welcome Jane'
      );
    });

    it('returns the key when a flat dotted key is missing', () => {
      const { result } = renderHookWith(
        linguaPageProps(makeLingua())
      );
      expect(result.current.__('auth.does-not-exist')).toBe(
        'auth.does-not-exist'
      );
    });
  });

  describe('when Lingua page props are absent', () => {
    it('falls back to safe defaults', () => {
      const { result } = renderHookWith({});
      expect(result.current.__('anything')).toBe('anything');
      expect(result.current.locale).toBe('en');
      expect(result.current.locales).toEqual(['en']);
      expect(result.current.direction).toBe('ltr');
      expect(result.current.isRtl).toBe(false);
      expect(result.current.translations).toEqual({});
    });

    it('handles page props without a lingua key', () => {
      const { result } = renderHookWith({ other: 'stuff' });
      expect(result.current.__('messages.welcome')).toBe('messages.welcome');
      expect(result.current.locale).toBe('en');
    });
  });

  describe('when Lingua page props are incomplete', () => {
    it('defaults missing fields while honoring present ones', () => {
      const { result } = renderHookWith(
        linguaPageProps(makeLingua({ locale: 'de', locales: undefined }))
      );
      expect(result.current.locale).toBe('de');
      expect(result.current.locales).toEqual(['en']);
      expect(result.current.direction).toBe('ltr');
      expect(result.current.isRtl).toBe(false);
    });
  });

  describe('when Inertia page props change', () => {
    it('reflects updated translations and locale on re-render', () => {
      const initial = linguaPageProps(
        makeLingua({ locale: 'en', translations: { messages: { welcome: 'Welcome' } } })
      );
      const updated = linguaPageProps(
        makeLingua({
          locale: 'fr',
          translations: { messages: { welcome: 'Bienvenue' } },
        })
      );

      const { result, rerender } = renderHookWith(initial);
      expect(result.current.__('messages.welcome')).toBe('Welcome');
      expect(result.current.locale).toBe('en');

      currentPage.props = updated;
      rerender();

      expect(result.current.__('messages.welcome')).toBe('Bienvenue');
      expect(result.current.locale).toBe('fr');
      // Keys that are no longer present fall back to their key.
      expect(result.current.__('messages.greeting')).toBe('messages.greeting');
    });
  });
});
