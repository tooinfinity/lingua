import { describe, expectTypeOf, it } from 'vitest';
import type { LinguaProps, LocaleMetadata, TranslationValue } from './types';
import linguaContractFixture from '../tests/fixtures/lingua-contract.json';

const isDirection = (value: string): value is LinguaProps['direction'] =>
  value === 'ltr' || value === 'rtl';

describe('TranslationValue (recursive translation-message type)', () => {
  it('keeps the canonical PHP payload fixture aligned with LinguaProps', () => {
    const { direction } = linguaContractFixture;
    if (!isDirection(direction)) throw new Error(`Invalid fixture direction: ${direction}`);
    const contractPayload: LinguaProps = {
      ...linguaContractFixture,
      direction,
      localeMetadata: linguaContractFixture.localeMetadata as Record<string, LocaleMetadata>,
    };

    expectTypeOf<keyof typeof linguaContractFixture>().toEqualTypeOf<keyof LinguaProps>();
    expectTypeOf(contractPayload).toEqualTypeOf<LinguaProps>();
    expectTypeOf<LinguaProps['locale']>().toEqualTypeOf<string>();
    expectTypeOf<LinguaProps['locales']>().toEqualTypeOf<string[]>();
    expectTypeOf<LinguaProps['direction']>().toEqualTypeOf<'ltr' | 'rtl'>();
    expectTypeOf<LinguaProps['isRtl']>().toEqualTypeOf<boolean>();
    expectTypeOf<LinguaProps['localeSwitchEndpoint']>().toEqualTypeOf<
      string | undefined
    >();
    expectTypeOf<LinguaProps['localeMetadata']>().toEqualTypeOf<
      Record<string, LocaleMetadata> | undefined
    >();
    expectTypeOf<LinguaProps['translations']>().toEqualTypeOf<
      Record<string, TranslationValue>
    >();
  });

  it('models nested maps and JSON-compatible scalar and list values', () => {
    const translations: LinguaProps['translations'] = {
      messages: { welcome: 'Welcome', greeting: 'Hello :name' },
      nested: { group: { deep: 'deep value' } },
      values: {
        quantity: 2,
        enabled: true,
        nullable: null,
        items: ['first', 'second', { label: 'third' }],
      },
    };
    expectTypeOf(translations).toMatchTypeOf<Record<string, TranslationValue>>();
  });

  it('accepts JSON-compatible scalar leaves', () => {
    const stringLeaf: TranslationValue = 'Welcome';
    const numberLeaf: TranslationValue = 42;
    const booleanLeaf: TranslationValue = true;
    const nullLeaf: TranslationValue = null;

    expectTypeOf(stringLeaf).toMatchTypeOf<TranslationValue>();
    expectTypeOf(numberLeaf).toMatchTypeOf<TranslationValue>();
    expectTypeOf(booleanLeaf).toMatchTypeOf<TranslationValue>();
    expectTypeOf(nullLeaf).toMatchTypeOf<TranslationValue>();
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
    if (typeof node === 'object' && node !== null && !Array.isArray(node)) {
      const candidate = node.welcome;
      if (typeof candidate === 'string') {
        leaf = candidate;
      }
    }
    expectTypeOf(leaf).toMatchTypeOf<string | undefined>();
  });
});
