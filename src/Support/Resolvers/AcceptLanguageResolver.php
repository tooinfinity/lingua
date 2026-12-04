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

        /** @var array{tag: string, quality: float, index: int}[] $ranges */
        $ranges = [];
        /** @var array<string, true> $excludedTags */
        $excludedTags = [];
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

            $rangeIndex = $index++;

            if ($quality <= 0.0) {
                $excludedTags[strtolower($languageTag)] = true;

                continue;
            }

            $ranges[] = [
                'tag' => $languageTag,
                'quality' => $quality,
                'index' => $rangeIndex,
            ];
        }

        // Sort by quality descending; preserve header order for equal qualities.
        uasort(
            $ranges,
            fn (array $a, array $b): int => $b['quality'] <=> $a['quality']
                ?: $a['index'] <=> $b['index'],
        );

        $candidates = [];
        $seen = [];

        foreach ($ranges as $range) {
            $subtags = explode('-', $range['tag']);

            while ($subtags !== []) {
                $candidate = implode('-', $subtags);
                $normalizedCandidate = strtolower($candidate);

                if (! isset($excludedTags[$normalizedCandidate]) && ! isset($seen[$normalizedCandidate])) {
                    $candidates[] = $candidate;
                    $seen[$normalizedCandidate] = true;
                }

                array_pop($subtags);
            }
        }

        return $candidates;
    }
}
