<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support\Resolvers;

use Illuminate\Http\Request;
use TooInfinity\Lingua\Contracts\LocaleResolverInterface;

final readonly class AcceptLanguageResolver implements LocaleResolverInterface
{
    public function resolve(Request $request): ?string
    {
        $candidates = $this->resolveAll($request);

        return $candidates[0] ?? null;
    }

    /**
     * @return array<string> Locale candidates ordered by quality (highest first)
     */
    public function resolveAll(Request $request): array
    {
        $header = (string) $request->headers->get('Accept-Language', '');

        if ($header === '') {
            return [];
        }

        /** @var array{tag: string, quality: float, index: int}[] $candidates */
        $candidates = [];
        $index = 0;

        foreach (explode(',', $header) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            if ($part === '*') {
                continue;
            }

            // Split off parameters such as ";q=0.9".
            $segments = explode(';', $part, 2);
            $languageTag = trim($segments[0]);
            if ($languageTag === '') {
                continue;
            }

            if ($languageTag === '*') {
                continue;
            }

            $quality = 1.0;
            if (isset($segments[1])) {
                foreach (explode(';', $segments[1]) as $param) {
                    $param = trim($param);

                    if (str_starts_with($param, 'q=')) {
                        $quality = (float) substr($param, 2);

                        break;
                    }
                }
            }

            $candidates[] = [
                'tag' => $languageTag,
                'quality' => $quality,
                'index' => $index++,
            ];
        }

        // Sort by quality descending; preserve header order for equal qualities.
        uasort(
            $candidates,
            fn (array $a, array $b): int => $b['quality'] <=> $a['quality']
                ?: $a['index'] <=> $b['index'],
        );

        return array_values(
            array_map(
                fn (array $candidate): string => $candidate['tag'],
                $candidates,
            ),
        );
    }
}
