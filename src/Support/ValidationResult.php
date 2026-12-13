<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support;

use function count;

/**
 * The result of validating translation catalogs against the reference locale.
 *
 * @internal
 */
final readonly class ValidationResult
{
    /**
     * @param  string  $reference  The reference (default) locale
     * @param  list<string>  $locales  The locales that were validated
     * @param  list<ValidationError>  $errors  The validation errors found
     */
    public function __construct(
        public string $reference,
        public array $locales,
        public array $errors,
    ) {}

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function errorCount(): int
    {
        return count($this->errors);
    }
}
