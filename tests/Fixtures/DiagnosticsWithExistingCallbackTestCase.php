<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Tests\Fixtures;

/**
 * Boots an application callback on the translator before Lingua registers its
 * diagnostics hook.
 */
abstract class DiagnosticsWithExistingCallbackTestCase extends DiagnosticsEnabledTestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            ExistingMissingKeyCallbackProvider::class,
            ...parent::getPackageProviders($app),
        ];
    }
}
