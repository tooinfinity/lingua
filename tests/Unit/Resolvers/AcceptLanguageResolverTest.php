<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use TooInfinity\Lingua\Support\Resolvers\AcceptLanguageResolver;

beforeEach(function (): void {
    $this->resolver = app(AcceptLanguageResolver::class);
});

describe('AcceptLanguageResolver', function (): void {
    it('returns null when no Accept-Language header is set', function (): void {
        $request = Request::create('/');
        $request->headers->remove('Accept-Language');

        expect($this->resolver->resolve($request))->toBeNull();
        expect($this->resolver->resolveAll($request))->toBe([]);
    });

    it('returns candidates sorted by quality descending', function (): void {
        $request = Request::create('/');
        $request->headers->set('Accept-Language', 'fr-CH, fr;q=0.9, en;q=0.8');

        expect($this->resolver->resolveAll($request))->toBe([
            'fr-CH',
            'fr',
            'en',
        ]);
    });

    it('returns the highest quality candidate from resolve', function (): void {
        $request = Request::create('/');
        $request->headers->set('Accept-Language', 'en;q=0.8, fr;q=0.9');

        expect($this->resolver->resolve($request))->toBe('fr');
    });

    it('defaults quality to 1.0 when no q parameter is present', function (): void {
        $request = Request::create('/');
        $request->headers->set('Accept-Language', 'de, en;q=0.5');

        expect($this->resolver->resolve($request))->toBe('de');
    });

    it('preserves header order for equal quality values', function (): void {
        $request = Request::create('/');
        $request->headers->set('Accept-Language', 'en, fr, de');

        expect($this->resolver->resolveAll($request))->toBe(['en', 'fr', 'de']);
    });

    it('skips the wildcard and empty ranges', function (): void {
        $request = Request::create('/');
        $request->headers->set('Accept-Language', 'fr, *, , ;q=0.5, *;q=0.5, en');

        expect($this->resolver->resolveAll($request))->toBe(['fr', 'en']);
    });

    it('parses quality values with extra parameters and adds fallbacks', function (): void {
        $request = Request::create('/');
        $request->headers->set('Accept-Language', 'fr-CH;q=0.9;foo=bar, en;q=0.8');

        expect($this->resolver->resolveAll($request))->toBe(['fr-CH', 'fr', 'en']);
    });

    it('returns progressively broader subtags after the exact tag', function (): void {
        $request = Request::create('/');
        $request->headers->set('Accept-Language', 'zh-Hant-TW');

        expect($this->resolver->resolveAll($request))->toBe(['zh-Hant-TW', 'zh-Hant', 'zh']);
    });

    it('skips q=0 ranges and their explicitly excluded fallbacks', function (): void {
        $request = Request::create('/');
        $request->headers->set('Accept-Language', 'fr;q=0, fr-CA;q=0.9, en;q=0.5, de;q=0');

        expect($this->resolver->resolveAll($request))->toBe(['fr-CA', 'en']);
    });

    it('preserves quality order across original ranges and their fallbacks', function (): void {
        $request = Request::create('/');
        $request->headers->set('Accept-Language', 'en-US;q=0.8, fr-CA;q=0.8, de;q=0.9');

        expect($this->resolver->resolveAll($request))->toBe(['de', 'en-US', 'en', 'fr-CA', 'fr']);
    });

    it('deduplicates a fallback also listed as an original range', function (): void {
        $request = Request::create('/');
        $request->headers->set('Accept-Language', 'en-US, en;q=0.8');

        expect($this->resolver->resolveAll($request))->toBe(['en-US', 'en']);
    });

    it('returns hyphenated tags for downstream normalization', function (): void {
        $request = Request::create('/');
        $request->headers->set('Accept-Language', 'en-US, pt-BR;q=0.7');

        expect($this->resolver->resolveAll($request))->toBe(['en-US', 'en', 'pt-BR', 'pt']);
    });
});
