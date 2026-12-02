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

    it('parses quality values with extra parameters', function (): void {
        $request = Request::create('/');
        $request->headers->set('Accept-Language', 'fr-CH;q=0.9;foo=bar, en;q=0.8');

        expect($this->resolver->resolveAll($request))->toBe(['fr-CH', 'en']);
    });

    it('returns hyphenated tags for downstream normalization', function (): void {
        $request = Request::create('/');
        $request->headers->set('Accept-Language', 'en-US, pt-BR;q=0.7');

        expect($this->resolver->resolveAll($request))->toBe(['en-US', 'pt-BR']);
    });
});
