<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use TooInfinity\Lingua\Lingua;

beforeEach(function (): void {
    $this->lingua = app(Lingua::class);
});

describe('Locale resolution', function (): void {
    it('uses the session locale when available', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);
        session()->put('lingua.locale', 'fr');

        $request = Request::create('/');
        $request->cookies->set('lingua_locale', 'en');

        expect($this->lingua->getLocale($request))->toBe('fr');
    });

    it('uses the cookie locale when session is empty and request provided', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);

        $request = Request::create('/');
        $request->cookies->set('lingua_locale', 'fr');

        expect($this->lingua->getLocale($request))->toBe('fr');
    });

    it('ignores cookie when no request is provided', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);
        session()->put('lingua.locale', 'en');

        expect($this->lingua->getLocale())->toBe('en');
    });

    it('falls back to default locale when no candidates are valid', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);
        config(['lingua.default' => 'fr']);

        $request = Request::create('/');
        $request->cookies->set('lingua_locale', 'de');

        expect($this->lingua->getLocale($request))->toBe('fr');
    });

    it('falls back to app locale when default is null', function (): void {
        config(['lingua.default' => null]);
        config(['app.locale' => 'de']);
        $lingua = new Lingua($this->app);

        expect($lingua->getLocale())->toBe('de');
    });

    it('normalizes locales from session and cookie', function (): void {
        config(['lingua.locales' => ['en_US', 'fr']]);

        session()->put('lingua.locale', 'EN-us');

        $request = Request::create('/');
        $request->cookies->set('lingua_locale', 'FR');

        expect($this->lingua->getLocale($request))->toBe('en_US');
    });

    it('uses cookie when session locale is unsupported', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);
        session()->put('lingua.locale', 'de');

        $request = Request::create('/');
        $request->cookies->set('lingua_locale', 'fr');

        expect($this->lingua->getLocale($request))->toBe('fr');
    });

    describe('Accept-Language resolver', function (): void {
        beforeEach(function (): void {
            config(['lingua.locales' => ['en', 'fr']]);
            config(['lingua.resolvers.accept_language.enabled' => true]);
        });

        it('resolves the best supported locale from the Accept-Language header', function (): void {
            $request = Request::create('/');
            $request->headers->set('Accept-Language', 'fr-CH, fr;q=0.9, en;q=0.8');

            expect($this->lingua->getLocale($request))->toBe('fr');
        });

        it('honors quality ordering over header order', function (): void {
            $request = Request::create('/');
            $request->headers->set('Accept-Language', 'en;q=0.5, fr;q=0.9');

            expect($this->lingua->getLocale($request))->toBe('fr');
        });

        it('falls back from a regional tag to a supported base locale', function (): void {
            $request = Request::create('/');
            $request->headers->set('Accept-Language', 'en-US');

            expect($this->lingua->getLocale($request))->toBe('en');
        });

        it('uses an exact supported regional locale before its base fallback', function (): void {
            config(['lingua.locales' => ['en', 'en_US']]);

            $request = Request::create('/');
            $request->headers->set('Accept-Language', 'en-US');

            expect($this->lingua->getLocale($request))->toBe('en_US');
        });

        it('does not resolve a locale explicitly excluded with q=0', function (): void {
            config(['lingua.default' => 'en']);

            $request = Request::create('/');
            $request->headers->set('Accept-Language', 'fr;q=0');

            expect($this->lingua->getLocale($request))->toBe('en');
        });

        it('normalizes hyphenated header locales before matching', function (): void {
            config(['lingua.locales' => ['en_US']]);

            $request = Request::create('/');
            $request->headers->set('Accept-Language', 'en-US');

            expect($this->lingua->getLocale($request))->toBe('en_US');
        });

        it('falls back to default when no header candidate is supported', function (): void {
            config(['lingua.default' => 'fr']);

            $request = Request::create('/');
            $request->headers->set('Accept-Language', 'de;q=0.9, it;q=0.8');

            expect($this->lingua->getLocale($request))->toBe('fr');
        });

        it('ignores the header when the resolver is disabled', function (): void {
            config(['lingua.resolvers.accept_language.enabled' => false]);
            config(['lingua.default' => 'fr']);

            $request = Request::create('/');
            $request->headers->set('Accept-Language', 'de');

            expect($this->lingua->getLocale($request))->toBe('fr');
        });

        it('is disabled by default', function (): void {
            config(['lingua.default' => 'fr']);

            $request = Request::create('/');
            $request->headers->set('Accept-Language', 'de');

            expect($this->lingua->getLocale($request))->toBe('fr');
        });
    });
});
