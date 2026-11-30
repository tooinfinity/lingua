import { describe, expectTypeOf, it } from 'vitest';
import type { LinguaProps, TranslationValue } from './types';

describe('TranslationValue (recursive translation-message type)', () => {
  it('models nested translation objects', () => {
    const translations: LinguaProps['translations'] = {
      messages: { welcome: 'Welcome', greeting: 'Hello :name' },
      nested: { group: { deep: 'deep value' } },
    };
    expectTypeOf(translations).toMatchTypeOf<Record<string, TranslationValue>>();
  });

  it('accepts string leaves', () => {
    const leaf: TranslationValue = 'Welcome';
    expectTypeOf(leaf).toMatchTypeOf<TranslationValue>();
  });

  it('rejects non-string leaves at compile time (PHP contract: strings only)', () => {
    // @ts-expect-error - boolean leaves are not part of the PHP contract
    const invalidBoolean: TranslationValue = true;
    // @ts-expect-error - number leaves are not part of the PHP contract
    const invalidNumber: TranslationValue = 42;
    // @ts-expect-error - null leaves are not part of the PHP contract
    const invalidNull: TranslationValue = null;
  });

  it('exposes the recursive type on LinguaProps.translations', () => {
    expectTypeOf<LinguaProps['translations']>().toMatchTypeOf<
      Record<string, TranslationValue>
    >();
  });

  it('lets consumers reach a string leaf through type narrowing (no any or casts)', () => {
    const lingua: LinguaProps = {
      locale: 'en',
      locales: ['en'],
      translations: { messages: { welcome: 'Welcome' } },
      direction: 'ltr',
      isRtl: false,
    };
    const node = lingua.translations.messages;
    let leaf: string | undefined;
    if (typeof node === 'object' && node !== null) {
      const candidate = node.welcome;
      if (typeof candidate === 'string') {
        leaf = candidate;
      }
    }
    expectTypeOf(leaf).toMatchTypeOf<string | undefined>();
  });
});
