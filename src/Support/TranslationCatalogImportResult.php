<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support;

/**
 * The outcome of a translation catalog import.
 *
 * @internal
 */
final readonly class TranslationCatalogImportResult
{
    /**
     * @param  bool  $dryRun  When true, no filesystem writes were performed
     * @param  list<array{locale: string, group: string|null, key: string, value: string}>  $additions  New keys to be inserted
     * @param  list<array{locale: string, group: string|null, key: string, value: string}>  $updates  Existing keys to be changed
     * @param  list<array{locale: string, group: string|null, key: string, value: string}>  $conflicts  Existing keys not changed because overwrite was disabled
     * @param  list<array{row: array{locale: string, group: string|null, key: string, value: string}, reason: string}>  $invalid
     * @param  list<array{locale: string, group: string|null, key: string, value: string}>  $duplicates  Repeated locale/group/key within the import
     */
    public function __construct(
        public bool $dryRun,
        public bool $writesPerformed,
        public array $additions,
        public array $updates,
        public array $conflicts,
        public array $invalid,
        public array $duplicates,
    ) {}

    public function hasChanges(): bool
    {
        return $this->additions !== [] || $this->updates !== [];
    }

    public function hasIssues(): bool
    {
        return $this->conflicts !== [] || $this->invalid !== [] || $this->duplicates !== [];
    }

    public function changeCount(): int
    {
        return count($this->additions) + count($this->updates);
    }
}
