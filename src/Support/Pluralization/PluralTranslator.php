<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support\Pluralization;

use Closure;
use Illuminate\Support\Str;
use TooInfinity\Lingua\Exceptions\InvalidPluralDefinitionException;

/**
 * Resolves plural catalog entries and formats the selected form.
 *
 * @internal
 */
final readonly class PluralTranslator
{
    /**
     * @param  Closure(string): array<string, mixed>  $translationsResolver
     */
    public function __construct(
        private PluralRules $rules,
        private Closure $translationsResolver,
    ) {}

    /**
     * Select and format a plural form for a translation key.
     *
     * A missing key returns the key unchanged. A key whose value is not a valid
     * plural catalog map throws {@see InvalidPluralDefinitionException}.
     *
     * @param  array<string, string|int|float>  $replace
     *
     * @throws InvalidPluralDefinitionException
     */
    public function choice(string $key, int|float $count, array $replace, string $locale): string
    {
        [$found, $definition] = $this->lookup(($this->translationsResolver)($locale), $key);

        if (! $found) {
            return $key;
        }

        [$forms, $fallback] = $this->forms($definition, $key, $locale);
        $category = $this->rules->select($locale, $count);
        $form = $forms[$category->value] ?? $forms[PluralCategory::Other->value] ?? $fallback;

        return $this->replace($form, $replace + ['count' => $count]);
    }

    /**
     * Resolve a key by exact match first, then by dot-notation traversal.
     *
     * The first element reports whether the key exists, so an existing `null`
     * value is validated instead of being treated as a missing key.
     *
     * @param  array<string, mixed>  $translations
     * @return array{0: bool, 1: mixed}
     */
    private function lookup(array $translations, string $key): array
    {
        if (array_key_exists($key, $translations)) {
            return [true, $translations[$key]];
        }

        $value = $translations;

        foreach (explode('.', $key) as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return [false, null];
            }

            $value = $value[$segment];
        }

        return [true, $value];
    }

    /**
     * Validate a plural catalog entry.
     *
     * Returns the category-to-form map and the first defined form in canonical
     * order. The second value is only used when both the selected category and
     * `other` are missing.
     *
     * @return array{0: array<string, string>, 1: string}
     *
     * @throws InvalidPluralDefinitionException
     */
    private function forms(mixed $definition, string $key, string $locale): array
    {
        if (! is_array($definition) || $definition === [] || array_is_list($definition)) {
            return throw InvalidPluralDefinitionException::forKey(
                $key,
                $locale,
                'Expected a non-empty map of plural categories.',
            );
        }

        $categories = array_flip(PluralCategory::names());
        $forms = [];

        foreach ($definition as $category => $form) {
            if (! is_string($category) || ! isset($categories[$category])) {
                return throw InvalidPluralDefinitionException::forKey(
                    $key,
                    $locale,
                    sprintf('Unknown plural category "%s".', (string) $category),
                );
            }

            if (! is_string($form)) {
                return throw InvalidPluralDefinitionException::forKey(
                    $key,
                    $locale,
                    sprintf('The "%s" category must be a string.', $category),
                );
            }

            $forms[$category] = $form;
        }

        $fallback = '';

        foreach (PluralCategory::names() as $name) {
            if (isset($forms[$name])) {
                $fallback = $forms[$name];

                break;
            }
        }

        return [$forms, $fallback];
    }

    /**
     * Apply Laravel-style `:placeholder` replacements, longest key first.
     *
     * The replacement set mirrors the React adapter's `applyReplacements()` so
     * both packages produce identical output for the same definition.
     *
     * @param  array<string, string|int|float>  $replace
     */
    private function replace(string $message, array $replace): string
    {
        /** @var array<string, string> $variants */
        $variants = [];

        foreach ($replace as $key => $value) {
            $stringValue = is_string($value) ? $value : (string) $value;

            $variants[Str::ucfirst($key)] = Str::ucfirst($stringValue);
            $variants[Str::upper($key)] = Str::upper($stringValue);
            $variants[$key] = $stringValue;
        }

        uksort(
            $variants,
            static fn (string|int $left, string|int $right): int => mb_strlen($right) <=> mb_strlen($left),
        );

        foreach ($variants as $placeholder => $value) {
            $message = str_replace(':'.$placeholder, $value, $message);
        }

        return $message;
    }
}
