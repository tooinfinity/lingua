<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Tests\Fixtures;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\Request;
use TooInfinity\Lingua\Contracts\LocaleResolverInterface;

final readonly class ConfigBackedLocaleResolver implements LocaleResolverInterface
{
    public function __construct(private ConfigRepository $config) {}

    public function resolve(Request $request): ?string
    {
        return $this->resolveAll($request)[0] ?? null;
    }

    /** @return array<string> */
    public function resolveAll(Request $request): array
    {
        /** @var array<string> $candidates */
        $candidates = $this->config->get('test.custom_resolver_candidates', []);

        return $candidates;
    }
}
