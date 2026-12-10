// @vitest-environment node
import { createElement } from 'react';
import { renderToString } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';
import type { LinguaProps } from './types';
import { useTranslations } from './useTranslations';
import { usePage } from '@inertiajs/react';

const currentPage = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', () => ({
  usePage: vi.fn(() => ({ props: currentPage.props })) as unknown as typeof usePage,
}));

const lingua: LinguaProps = {
  locale: 'en',
  locales: ['en', 'fr'],
  translations: {
    messages: {
      welcome: 'Welcome',
      greeting: 'Hello :name',
    },
  },
  direction: 'ltr',
  isRtl: false,
};

function TranslatedContent() {
  const { __, direction } = useTranslations();

  return createElement(
    'main',
    { dir: direction },
    createElement('h1', null, __('messages.welcome')),
    createElement('p', null, __('messages.greeting', { name: 'Jane' }))
  );
}

describe('useTranslations server rendering', () => {
  it('renders translations with react-dom/server in a Node environment', () => {
    expect(typeof globalThis.window).toBe('undefined');
    expect(typeof globalThis.document).toBe('undefined');
    currentPage.props = { lingua };

    const html = renderToString(createElement(TranslatedContent));

    expect(html).toContain('<main dir="ltr">');
    expect(html).toContain('<h1>Welcome</h1>');
    expect(html).toContain('<p>Hello Jane</p>');
  });
});
