<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support\Types;

/**
 * Flattens a translation catalog into the dotted keys a frontend runtime can
 * resolve and the literal messages behind each key.
 *
 * A key is emitted only when the runtime can resolve it:
 *
 * - Nested maps are reached with dot notation (`messages.welcome`), so nested
 *   keys that contain a dot are not emitted.
 * - With the JSON driver, a top-level literal key that contains a dot wins over
 *   nested traversal, so it is emitted with its own value.
 * - Non-string leaves are not emitted because the adapters return the key for
 *   them. Plural maps are emitted as a map of CLDR category to literal message,
 *   so the adapter can type `choice()` separately from `__()`.
 *
 * @internal
 */
final class TranslationTypeGenerator
{
    /**
     * @var array<string>
     */
    private const array PLURAL_CATEGORIES = ['zero', 'one', 'two', 'few', 'many', 'other'];

    /**
     * @param  array<string, mixed>  $translations
     * @return array<string, string|array<string, string>>
     */
    public function generate(array $translations, bool $jsonDriver): array
    {
        $messages = [];

        if ($jsonDriver) {
            // Exact top-level JSON keys take precedence over nested paths.
            foreach ($translations as $key => $value) {
                if (str_contains($key, '.')) {
                    $this->addLiteral($key, $value, $messages);
                }
            }
        }

        $this->flatten($translations, '', 0, $messages);

        ksort($messages, SORT_STRING);

        return $messages;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<string, string|array<string, string>>  $messages
     */
    private function flatten(array $values, string $prefix, int $depth, array &$messages): void
    {
        foreach ($values as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            $fullKey = $prefix === '' ? $key : $prefix.'.'.$key;

            // Dot traversal can never reach a key that contains a dot. Only an
            // exact top-level JSON key is resolvable, and it was added above.
            if (str_contains($key, '.')) {
                continue;
            }

            if (is_string($value)) {
                $this->addMessage($fullKey, $value, $messages);

                continue;
            }

            if (! is_array($value)) {
                continue;
            }

            $pluralForms = $this->pluralForms($value);

            if ($pluralForms !== null) {
                $this->addMessage($fullKey, $pluralForms, $messages);

                continue;
            }

            $this->flatten($value, $fullKey, $depth + 1, $messages);
        }
    }

    /**
     * @param  array<string, string|array<string, string>>  $messages
     */
    private function addLiteral(string $key, mixed $value, array &$messages): void
    {
        if (is_string($value)) {
            $this->addMessage($key, $value, $messages);

            return;
        }

        if (! is_array($value)) {
            return;
        }

        $pluralForms = $this->pluralForms($value);

        if ($pluralForms !== null) {
            $this->addMessage($key, $pluralForms, $messages);
        }
    }

    /**
     * @param  string|array<string, string>  $message
     * @param  array<string, string|array<string, string>>  $messages
     */
    private function addMessage(string $key, string|array $message, array &$messages): void
    {
        // An exact literal key wins over a nested path with the same spelling.
        if (array_key_exists($key, $messages)) {
            return;
        }

        $messages[$key] = $message;
    }

    /**
     * Return the forms of a plural catalog in canonical category order.
     *
     * @param  array<array-key, mixed>  $value
     * @return array<string, string>|null
     */
    private function pluralForms(array $value): ?array
    {
        if ($value === [] || array_is_list($value)) {
            return null;
        }

        $forms = [];

        foreach (self::PLURAL_CATEGORIES as $category) {
            if (! array_key_exists($category, $value)) {
                continue;
            }

            if (! is_string($value[$category])) {
                return null;
            }

            $forms[$category] = $value[$category];
        }

        // A map with a key outside the CLDR set is not a plural catalog.
        if (count($forms) !== count($value)) {
            return null;
        }

        return $forms;
    }
}
