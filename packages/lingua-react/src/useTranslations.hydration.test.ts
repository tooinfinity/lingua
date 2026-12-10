import { act, createElement } from 'react';
import { hydrateRoot, type Root } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { afterAll, afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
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

describe('useTranslations hydration', () => {
  let root: Root | undefined;
  const originalActEnvironment = (globalThis as typeof globalThis & {
    IS_REACT_ACT_ENVIRONMENT?: boolean;
  }).IS_REACT_ACT_ENVIRONMENT;

  beforeAll(() => {
    (globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean })
      .IS_REACT_ACT_ENVIRONMENT = true;
  });

  afterAll(() => {
    (globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean })
      .IS_REACT_ACT_ENVIRONMENT = originalActEnvironment;
  });

  afterEach(async () => {
    if (root) {
      await act(async () => root?.unmount());
      root = undefined;
    }
    document.body.innerHTML = '';
  });

  it('hydrates server markup with the same Inertia payload without recoverable errors', async () => {
    currentPage.props = { lingua };
    const serverHtml = renderToString(createElement(TranslatedContent));
    const container = document.createElement('div');
    container.innerHTML = serverHtml;
    document.body.appendChild(container);
    const recoverableErrors: unknown[] = [];

    await act(async () => {
      root = hydrateRoot(container, createElement(TranslatedContent), {
        onRecoverableError: (error) => recoverableErrors.push(error),
      });
    });

    expect(recoverableErrors).toEqual([]);
    expect(container.innerHTML).toContain('<h1>Welcome</h1>');
    expect(container.innerHTML).toContain('<p>Hello Jane</p>');
  });
});
