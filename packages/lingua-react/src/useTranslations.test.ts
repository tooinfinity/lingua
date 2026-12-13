import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest';
import { renderHook, render, cleanup } from '@testing-library/react';
import { StrictMode, createElement } from 'react';
import type { LinguaProps, TranslationValue, UseTranslationsReturn } from './types';
import { applyReplacements, useTranslations } from './useTranslations';
import { usePage } from '@inertiajs/react';
import linguaContractFixture from '../tests/fixtures/lingua-contract.json';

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

const isTranslationTree = (value: unknown): boolean => {
  if (value === null || ['string', 'number', 'boolean'].includes(typeof value)) {
    return true;
  }

  if (Array.isArray(value)) {
    return value.every(isTranslationTree);
  }

  return (
    typeof value === 'object' &&
    Object.values(value).every(isTranslationTree)
  );
};

describe('applyReplacements (literal-safe placeholder interpolation)', () => {
  it('replaces Laravel lowercase, ucfirst, and uppercase placeholder forms', () => {
    expect(
      applyReplacements(':name / :Name / :NAME', { name: 'jane doe' })
    ).toBe('jane doe / Jane doe / JANE DOE');
  });

  it('preserves exact replacement values when generated case variants overlap', () => {
    expect(applyReplacements(':name / :Name / :NAME', { Name: 'mIXed' })).toBe(
      ':name / mIXed / MIXED'
    );
  });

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

  it('keeps replacement-token characters literal across all placeholder forms', () => {
    const replacement = '$& $1 \\\\$2';
    expect(
      applyReplacements(':name / :Name / :NAME', { name: replacement })
    ).toBe(`${replacement} / ${replacement} / ${replacement}`);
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

  it('preserves prefix-collision handling across Laravel case variants', () => {
    const template = ':name_count / :Name_count / :NAME_COUNT; :name / :Name / :NAME';
    const expected = '3 / 3 / 3; Jane / Jane / JANE';

    expect(applyReplacements(template, { name: 'Jane', name_count: 3 })).toBe(expected);
    expect(applyReplacements(template, { name_count: 3, name: 'Jane' })).toBe(expected);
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

  it('inserts a placeholder-looking replacement value literally (single pass)', () => {
    expect(applyReplacements(':a :b', { a: ':b', b: 'done' })).toBe(':b done');
    expect(applyReplacements(':a :b', { b: 'done', a: ':b' })).toBe(':b done');
    expect(applyReplacements(':b :a', { a: ':b', b: 'done' })).toBe('done :b');
  });

  it('keeps placeholder-looking replacement values literal across repeated placeholders', () => {
    expect(applyReplacements(':a :a', { a: ':b' })).toBe(':b :b');
    expect(applyReplacements(':a :b :a', { a: ':b', b: 'done' })).toBe(
      ':b done :b'
    );
  });

  it('produces the same result regardless of replacement object key order', () => {
    const reversed = { b: 'done', a: ':b' };
    expect(applyReplacements(':a :b', { a: ':b', b: 'done' })).toBe(
      applyReplacements(':a :b', reversed)
    );
    expect(applyReplacements(':a :b :a', { a: ':b', b: 'done' })).toBe(
      applyReplacements(':a :b :a', reversed)
    );
    expect(
      applyReplacements(':name_count and :name', { name: 'Jane', name_count: 3 })
    ).toBe(
      applyReplacements(':name_count and :name', { name_count: 3, name: 'Jane' })
    );
  });

  it('resolves case-variant collisions deterministically regardless of key order', () => {
    const first = { name: 'lower', Name: 'upper' };
    const second = { Name: 'upper', name: 'lower' };

    expect(applyReplacements(':Name', first)).toBe(applyReplacements(':Name', second));
    expect(applyReplacements(':Name', first)).toBe('upper');
    expect(applyReplacements(':name', first)).toBe('lower');
    expect(applyReplacements(':NAME', first)).toBe(applyReplacements(':NAME', second));
  });
});

describe('useTranslations', () => {
  it('consumes the canonical PHP Inertia payload contract', () => {
    const { result } = renderHookWith({ lingua: linguaContractFixture });

    expect(result.current.locale).toBe('ar');
    expect(result.current.locales).toEqual(['en', 'fr', 'ar']);
    expect(result.current.direction).toBe('rtl');
    expect(result.current.isRtl).toBe(true);
    expect(result.current.localeSwitchEndpoint).toBe('/locale');
    expect(result.current.translations).toEqual(linguaContractFixture.translations);
    expect(isTranslationTree(result.current.translations)).toBe(true);
    expect(result.current.__('messages.welcome')).toBe('مرحباً');
    expect(result.current.__('messages.greeting', { name: 'ليلى' })).toBe('مرحباً ليلى');
    expect(result.current.__('nested.group.deep')).toBe('قيمة عميقة');
    expect(result.current.__('auth.login')).toBe('تسجيل الدخول');
    expect(result.current.__('values.quantity')).toBe('values.quantity');
    expect(result.current.__('values.items')).toBe('values.items');
    expect(result.current.localeMetadata).toEqual(linguaContractFixture.localeMetadata);
    expect(result.current.localeMetadata.ar.displayName).toBe('Arabic');
    expect(result.current.localeMetadata.ar.nativeName).toBe('العربية');
    expect(result.current.localeMetadata.ar.direction).toBe('rtl');
    expect(result.current.localeMetadata.en.displayName).toBe('English');
    expect(result.current.localeMetadata.en.direction).toBe('ltr');
  });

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

    it('exposes the locale-switch endpoint from the payload', () => {
      const { result } = renderHookWith(
        linguaPageProps(makeLingua({ localeSwitchEndpoint: '/admin/locale' }))
      );
      expect(result.current.localeSwitchEndpoint).toBe('/admin/locale');
    });

    it('falls back to the default locale-switch endpoint for older payloads', () => {
      const { result } = renderHookWith(linguaPageProps(makeLingua()));
      expect(result.current.localeSwitchEndpoint).toBe('/locale');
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

    it('exposes locale metadata from the payload', () => {
      const { result } = renderHookWith(
        linguaPageProps(
          makeLingua({
            localeMetadata: {
              ar: { displayName: 'Arabic', nativeName: 'العربية', direction: 'rtl' },
            },
          })
        )
      );
      expect(result.current.localeMetadata).toEqual({
        ar: { displayName: 'Arabic', nativeName: 'العربية', direction: 'rtl' },
      });
      expect(result.current.localeMetadata.ar.displayName).toBe('Arabic');
      expect(result.current.localeMetadata.ar.direction).toBe('rtl');
    });

    it('falls back to an empty object for locale metadata in older payloads', () => {
      const lingua = makeLingua();
      delete lingua.localeMetadata;

      const { result } = renderHookWith(linguaPageProps(lingua));

      expect(result.current.localeMetadata).toEqual({});
    });

    it('exposes locale metadata from the canonical contract fixture', () => {
      const { result } = renderHookWith({ lingua: linguaContractFixture });

      expect(result.current.localeMetadata.ar).toEqual({
        displayName: 'Arabic',
        nativeName: 'العربية',
        direction: 'rtl',
      });
      expect(result.current.localeMetadata.fr.nativeName).toBe('français');
      expect(result.current.localeMetadata.en.displayName).toBe('English');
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

    it('applies Laravel placeholder case variants through __', () => {
      const { result } = renderHookWith(
        linguaPageProps(
          makeLingua({
            translations: { messages: { greeting: ':name / :Name / :NAME' } },
          })
        )
      );
      expect(result.current.__('messages.greeting', { name: 'jane' })).toBe(
        'jane / Jane / JANE'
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

    it('returns the key for supported non-string terminal values', () => {
      const { result } = renderHookWith(
        linguaPageProps(
          makeLingua({
            translations: {
              values: {
                number: 42,
                boolean: false,
                nullable: null,
                list: ['first', 'second'],
                object: { enabled: true },
              },
            },
          })
        )
      );

      expect(result.current.__('values.number')).toBe('values.number');
      expect(result.current.__('values.boolean')).toBe('values.boolean');
      expect(result.current.__('values.nullable')).toBe('values.nullable');
      expect(result.current.__('values.list')).toBe('values.list');
      expect(result.current.__('values.object')).toBe('values.object');
      expect(result.current.translations.values).toEqual({
        number: 42,
        boolean: false,
        nullable: null,
        list: ['first', 'second'],
        object: { enabled: true },
      });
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
      expect(result.current.localeSwitchEndpoint).toBe('/locale');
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

  describe('browser-environment safety guard (not a server render)', () => {
    it('reads only Inertia props and never touches browser-only storage/location APIs during render', () => {
      const touched = new Set<string>();
      // `window`/`document` are provided by the happy-dom environment and are
      // also read by the React test harness itself, so they are observed but
      // not asserted on. The hook source only reads `props.lingua`; this test
      // locks in that it never reaches for SSR-breaking storage/location APIs.
      const keys = [
        'window',
        'document',
        'localStorage',
        'sessionStorage',
        'location',
      ] as const;
      const originals = new Map<string, PropertyDescriptor | undefined>();

      for (const key of keys) {
        originals.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
        Object.defineProperty(globalThis, key, {
          configurable: true,
          enumerable: true,
          get() {
            touched.add(key);
            const original = originals.get(key);
            return original?.get
              ? original.get.call(globalThis)
              : original?.value ?? undefined;
          },
          set() {},
        });
      }

      try {
        // Simulate a server render: the hook receives only Inertia page props.
        renderHookWith(linguaPageProps(makeLingua()));
        for (const key of ['localStorage', 'sessionStorage', 'location'] as const) {
          expect(touched).not.toContain(key);
        }
      } finally {
        for (const [key, desc] of originals) {
          if (desc) Object.defineProperty(globalThis, key, desc);
          else delete (globalThis as any)[key];
        }
      }
    });
  });

  describe('Inertia props update after initial render (not React hydration)', () => {
    it('reflects updated Inertia props after rerender', () => {
      const server = linguaPageProps(
        makeLingua({
          locale: 'en',
          translations: { messages: { welcome: 'Welcome', greeting: 'Hello :name' } },
        })
      );
      const client = linguaPageProps(
        makeLingua({
          locale: 'fr',
          translations: {
            messages: { welcome: 'Bienvenue', greeting: 'Bonjour :name' },
          },
        })
      );

      const { result, rerender } = renderHookWith(server);

      // The initial Inertia props provide the expected translations and locale.
      expect(result.current.__('messages.welcome')).toBe('Welcome');
      expect(result.current.locale).toBe('en');
      expect(result.current.__('messages.greeting', { name: 'Jane' })).toBe(
        'Hello Jane'
      );

      // Updating the mocked page props and rerendering reflects the new payload.
      currentPage.props = client;
      rerender();

      expect(result.current.__('messages.welcome')).toBe('Bienvenue');
      expect(result.current.locale).toBe('fr');
      expect(result.current.__('messages.greeting', { name: 'Jane' })).toBe(
        'Bonjour Jane'
      );
      // Keys removed in the client payload fall back to their key.
      expect(result.current.__('messages.farewell')).toBe('messages.farewell');
    });
  });

  describe('React Strict Mode (double render)', () => {
    afterEach(cleanup);

    it('produces identical __() results and metadata across the two render invocations', () => {
      const captured: UseTranslationsReturn[] = [];
      const usePageMock = usePage as unknown as ReturnType<typeof vi.fn>;

      const Capturing = () => {
        captured.push(useTranslations());
        return null;
      };

      currentPage.props = linguaPageProps(
        makeLingua({
          locale: 'en',
          translations: { messages: { welcome: 'Welcome' } },
        })
      );

      usePageMock.mockClear();
      render(createElement(StrictMode, null, createElement(Capturing)));

      // Strict Mode double-invokes render functions in development/test.
      expect(captured).toHaveLength(2);
      expect(usePageMock).toHaveBeenCalledTimes(2);

      // Deterministic, identical output across both invocations.
      expect(captured[0].__('messages.welcome')).toBe('Welcome');
      expect(captured[1].__('messages.welcome')).toBe('Welcome');
      expect(captured[0].locale).toBe(captured[1].locale);
      expect(captured[0].locales).toEqual(captured[1].locales);
      expect(captured[0].direction).toBe(captured[1].direction);
      expect(captured[0].isRtl).toBe(captured[1].isRtl);
    });
  });
});
