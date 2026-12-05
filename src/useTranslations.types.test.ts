import { describe, expectTypeOf, it } from 'vitest';
import type { LinguaProps, TranslationValue } from './types';
import linguaContractFixture from '../tests/fixtures/lingua-contract.json';

const isDirection = (value: string): value is LinguaProps['direction'] =>
  value === 'ltr' || value === 'rtl';

describe('TranslationValue (recursive translation-message type)', () => {
  it('keeps the canonical PHP payload fixture aligned with LinguaProps', () => {
    const { direction } = linguaContractFixture;
    if (!isDirection(direction)) throw new Error(`Invalid fixture direction: ${direction}`);
    const contractPayload: LinguaProps = { ...linguaContractFixture, direction };

    expectTypeOf<keyof typeof linguaContractFixture>().toEqualTypeOf<keyof LinguaProps>();
    expectTypeOf(contractPayload).toEqualTypeOf<LinguaProps>();
    expectTypeOf<LinguaProps['locale']>().toEqualTypeOf<string>();
    expectTypeOf<LinguaProps['locales']>().toEqualTypeOf<string[]>();
    expectTypeOf<LinguaProps['direction']>().toEqualTypeOf<'ltr' | 'rtl'>();
    expectTypeOf<LinguaProps['isRtl']>().toEqualTypeOf<boolean>();
    expectTypeOf<LinguaProps['localeSwitchEndpoint']>().toEqualTypeOf<
      string | undefined
    >();
    expectTypeOf<LinguaProps['translations']>().toEqualTypeOf<
      Record<string, TranslationValue>
    >();
  });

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
