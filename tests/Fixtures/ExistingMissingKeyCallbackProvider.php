<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Tests\Fixtures;

use Illuminate\Support\ServiceProvider;

/**
 * Registers a missing-key callback on Laravel's translator before Lingua boots.
 */
final class ExistingMissingKeyCallbackProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->make('translator')->handleMissingKeysUsing(
            fn (string $key): string => 'app:'.$key,
        );
    }
}
