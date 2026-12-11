<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Exceptions;

use InvalidArgumentException;
use TooInfinity\Lingua\Support\Pluralization\PluralCategory;

final class InvalidPluralDefinitionException extends InvalidArgumentException
{
    /**
     * Build an exception that names the key, the locale, and the expected shape.
     */
    public static function forKey(string $key, string $locale, string $reason): self
    {
        return new self(sprintf(
            'Invalid plural definition for translation key "%s" in locale "%s": %s Expected a map of CLDR plural categories (%s) to strings, for example ["one" => ":count item", "other" => ":count items"].',
            $key,
            $locale,
            $reason,
            implode(', ', PluralCategory::names()),
        ));
    }
}
