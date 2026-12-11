import { describe, expectTypeOf, it } from 'vitest';
import type { TranslationMessages } from '../tests/fixtures/lingua-types.generated';
import type { TypedChoiceFunction, TypedTranslateFunction } from './types';
import { useTranslations } from './useTranslations';
import type { UseTranslationsReturn } from './useTranslations';

// These functions are never called. They compile the actual generated fixture
// (verified against `php artisan lingua:types` output by the PHP test suite)
// through the typed hook.
const generatedCatalogCalls = (): void => {
  const { __, choice } = useTranslations<TranslationMessages>();

  __('messages.greeting', { name: 'Ada' });
  __('messages.welcome');
  __('auth.login');

  choice('messages.apples', 2);
  choice('messages.items', 3, { name: 'Ada' });
};

const invalidGeneratedCatalogCalls = (): void => {
  const { __, choice } = useTranslations<TranslationMessages>();

  // @ts-expect-error plural entries are not string translations
  __('messages.apples');
  // @ts-expect-error string entries are not plural translations
  choice('messages.welcome', 1);
  // @ts-expect-error replacements are required for a plural entry with :name
  choice('messages.items', 2);
  // @ts-expect-error unknown replacement name
  choice('messages.items', 2, { username: 'Ada' });
  // @ts-expect-error unknown translation key
  __('messages.missing');
  // @ts-expect-error unknown plural key
  choice('messages.missing', 1);
};

describe('generated catalog fixture', function () {
  it('compiles the generated fixture through the typed hook', function () {
    expectTypeOf(generatedCatalogCalls).toBeFunction();
    expectTypeOf(invalidGeneratedCatalogCalls).toBeFunction();
  });

  it('maps the generated fixture to typed __ and choice functions', function () {
    expectTypeOf<UseTranslationsReturn<TranslationMessages>['__']>().toEqualTypeOf<
      TypedTranslateFunction<TranslationMessages>
    >();
    expectTypeOf<UseTranslationsReturn<TranslationMessages>['choice']>().toEqualTypeOf<
      TypedChoiceFunction<TranslationMessages>
    >();
  });
});
