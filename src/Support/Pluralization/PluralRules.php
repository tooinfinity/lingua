<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support\Pluralization;

use Locale;
use MessageFormatter;

/**
 * Selects the CLDR plural category for a count in a locale.
 *
 * ICU (ext-intl) performs the selection, so PHP and the browser's
 * `Intl.PluralRules` agree. Without ext-intl, only the English one/other rule
 * is available.
 *
 * @internal
 */
final class PluralRules
{
    private const string INTL_PATTERN = '{0, plural, zero{zero} one{one} two{two} few{few} many{many} other{other}}';

    /**
     * Locale formatters, keyed by locale.
     *
     * @var array<string, MessageFormatter>
     */
    private array $formatters = [];

    private readonly bool $useIntl;

    /**
     * @param  bool|null  $useIntl  Force or disable ICU selection; null detects ext-intl.
     */
    public function __construct(?bool $useIntl = null)
    {
        $this->useIntl = $useIntl ?? extension_loaded('intl');
    }

    /**
     * Select the plural category for a count in a locale.
     */
    public function select(string $locale, int|float $count): PluralCategory
    {
        if ($this->useIntl) {
            $category = $this->intlCategory($locale, $count);

            if ($category instanceof PluralCategory) {
                return $category;
            }
        }

        return $this->fallbackCategory($count);
    }

    /**
     * Select the category with ICU plural rules.
     */
    private function intlCategory(string $locale, int|float $count): ?PluralCategory
    {
        $formatter = $this->formatter($locale);

        if (! $formatter instanceof MessageFormatter) {
            return null;
        }

        $formatted = $formatter->format([$count]);

        return PluralCategory::tryFrom(is_string($formatted) ? $formatted : '');
    }

    /**
     * Build and cache the ICU formatter used to read the selected category.
     */
    private function formatter(string $locale): ?MessageFormatter
    {
        $candidate = str_replace('_', '-', $locale);

        if (Locale::canonicalize($candidate) === null) {
            return null;
        }

        return $this->formatters[$locale] ??= new MessageFormatter($candidate, self::INTL_PATTERN);
    }

    /**
     * Select the category without ICU, using the English one/other rule.
     */
    private function fallbackCategory(int|float $count): PluralCategory
    {
        return (float) $count === 1.0 ? PluralCategory::One : PluralCategory::Other;
    }
}
