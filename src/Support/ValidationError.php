<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support;

/**
 * A single validation error found while comparing a locale against the
 * reference (default) locale.
 *
 * @internal
 */
final readonly class ValidationError
{
    /**
     * @param  string  $locale  The locale that was validated
     * @param  string|null  $group  The translation group, or null for the JSON driver
     * @param  string|null  $key  The dotted translation key (relative to the group for PHP, absolute for JSON)
     * @param  string  $type  One of the TYPE_* constants
     * @param  array<string, mixed>  $context  Additional details specific to the error type
     */
    public function __construct(
        public string $locale,
        public ?string $group,
        public ?string $key,
        public string $type,
        public string $message,
        public array $context = [],
    ) {}
}
