<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support\Pluralization;

/**
 * The CLDR plural categories used by the canonical plural catalog form.
 *
 * @internal
 */
enum PluralCategory: string
{
    case Zero = 'zero';
    case One = 'one';
    case Two = 'two';
    case Few = 'few';
    case Many = 'many';
    case Other = 'other';

    /**
     * Get every category name in its canonical documentation order.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return array_map(
            static fn (self $category): string => $category->value,
            self::cases(),
        );
    }
}
