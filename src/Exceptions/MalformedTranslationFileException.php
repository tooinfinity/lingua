<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Thrown when a JSON translation file cannot be decoded or does not match the
 * supported translation payload shape (a flat object of key-value pairs).
 */
final class MalformedTranslationFileException extends RuntimeException
{
    public function __construct(
        string $path,
        string $message,
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            sprintf('Malformed translation file "%s": %s', $path, $message),
            $code,
            $previous,
        );
    }
}
