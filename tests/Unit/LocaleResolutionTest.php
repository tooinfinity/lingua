<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use TooInfinity\Lingua\Contracts\LocaleResolverInterface;
use TooInfinity\Lingua\Exceptions\UnsupportedLocaleException;
use TooInfinity\Lingua\Lingua;
use TooInfinity\Lingua\Tests\Fixtures\ConfigBackedLocaleResolver;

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

    it('uses the session locale when no explicit request argument is passed', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);
        session()->put('lingua.locale', 'en');

        expect($this->lingua->getLocale())->toBe('en');
    });

    it('uses the container request cookie when the request argument is omitted', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);
        session()->forget('lingua.locale');

        $request = Request::create('/');
        $request->cookies->set('lingua_locale', 'fr');

        $this->app->instance(Request::class, $request);

        expect($this->lingua->getLocale())->toBe('fr');
    });

    it('falls back to default locale when no candidates are valid', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);
        config(['lingua.default' => 'fr']);

        $request = Request::create('/');
        $request->cookies->set('lingua_locale', 'de');

        expect($this->lingua->getLocale($request))->toBe('fr');
    });

    it('falls back to app locale when default is null', function (): void {
        config([
            'lingua.default' => null,
            'lingua.locales' => ['en', 'fr', 'es', 'de'],
            'app.locale' => 'de',
        ]);
        $lingua = new Lingua($this->app);

        expect($lingua->getLocale())->toBe('de');
    });

    it('throws when app locale fallback is unsupported', function (): void {
        config([
            'lingua.default' => null,
            'lingua.locales' => ['en', 'fr'],
            'app.locale' => 'de',
        ]);
        $lingua = new Lingua($this->app);

        expect(fn (): string => $lingua->getLocale())
            ->toThrow(UnsupportedLocaleException::class);
    });

    it('normalizes locales from session and cookie', function (): void {
        config(['lingua.locales' => ['en', 'en_US', 'fr']]);

        session()->put('lingua.locale', 'EN-us');

        $request = Request::create('/');
        $request->cookies->set('lingua_locale', 'FR');

        expect($this->lingua->getLocale($request))->toBe('en_US');
    });

    it('returns canonical script and region casing from session values', function (): void {
        config(['lingua.locales' => ['en', 'zh_Hant_TW']]);
        session()->put('lingua.locale', 'ZH-hANT-tw');

        expect($this->lingua->getLocale())->toBe('zh_Hant_TW');
    });

    it('uses cookie when session locale is unsupported', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);
        session()->put('lingua.locale', 'de');

        $request = Request::create('/');
        $request->cookies->set('lingua_locale', 'fr');

        expect($this->lingua->getLocale($request))->toBe('fr');
    });

    describe('Custom resolvers', function (): void {
        it('resolves configured custom resolvers through the container', function (): void {
            config([
                'lingua.locales' => ['en', 'fr'],
                'lingua.resolvers.custom' => [],
                'test.custom_resolver_candidates' => ['fr'],
            ]);

            config(['lingua.resolvers.custom' => [ConfigBackedLocaleResolver::class]]);

            expect($this->lingua->getLocale())->toBe('fr');
        });

        it('tries custom resolvers in configured order', function (): void {
            config([
                'lingua.locales' => ['en', 'fr', 'es'],
                'lingua.resolvers.custom' => [],
            ]);

            $first = new class implements LocaleResolverInterface
            {
                public bool $resolved = false;

                public function resolve(Request $request): ?string
                {
                    return null;
                }

                /** @return array<string> */
                public function resolveAll(Request $request): array
                {
                    $this->resolved = true;

                    return ['fr'];
                }
            };

            $second = new class implements LocaleResolverInterface
            {
                public bool $resolved = false;

                public function resolve(Request $request): ?string
                {
                    return null;
                }

                /** @return array<string> */
                public function resolveAll(Request $request): array
                {
                    $this->resolved = true;

                    return ['es'];
                }
            };

            app()->instance($first::class, $first);
            app()->instance($second::class, $second);
            config(['lingua.resolvers.custom' => [$first::class, $second::class]]);

            expect($this->lingua->getLocale())->toBe('fr')
                ->and($first->resolved)->toBeTrue()
                ->and($second->resolved)->toBeFalse();
        });

        it('skips unsupported candidates and continues through custom resolvers', function (): void {
            config([
                'lingua.locales' => ['en', 'fr', 'es'],
                'lingua.resolvers.custom' => [],
            ]);

            $unsupportedResolver = new class implements LocaleResolverInterface
            {
                public function resolve(Request $request): ?string
                {
                    return null;
                }

                /** @return array<string> */
                public function resolveAll(Request $request): array
                {
                    return ['de'];
                }
            };

            $supportedResolver = new class implements LocaleResolverInterface
            {
                public function resolve(Request $request): ?string
                {
                    return null;
                }

                /** @return array<string> */
                public function resolveAll(Request $request): array
                {
                    return ['es'];
                }
            };

            app()->instance($unsupportedResolver::class, $unsupportedResolver);
            app()->instance($supportedResolver::class, $supportedResolver);
            config(['lingua.resolvers.custom' => [$unsupportedResolver::class, $supportedResolver::class]]);

            expect($this->lingua->getLocale())->toBe('es');
        });

        it('keeps built-in resolvers ahead of custom resolvers', function (): void {
            config([
                'lingua.locales' => ['en', 'fr', 'es'],
                'lingua.resolvers.custom' => [],
            ]);
            session()->put('lingua.locale', 'fr');

            $resolver = new class implements LocaleResolverInterface
            {
                public function resolve(Request $request): ?string
                {
                    return null;
                }

                /** @return array<string> */
                public function resolveAll(Request $request): array
                {
                    return ['es'];
                }
            };

            app()->instance($resolver::class, $resolver);
            config(['lingua.resolvers.custom' => [$resolver::class]]);

            expect($this->lingua->getLocale())->toBe('fr');
        });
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
            config(['lingua.locales' => ['en', 'en_US']]);

            $request = Request::create('/');
            $request->headers->set('Accept-Language', 'en-US');

            expect($this->lingua->getLocale($request))->toBe('en_US');
        });

        it('matches and returns canonical script and region subtags from headers', function (): void {
            config(['lingua.locales' => ['en', 'zh_Hant', 'zh_Hant_TW']]);

            $request = Request::create('/');
            $request->headers->set('Accept-Language', 'ZH-hANT-tw');

            expect($this->lingua->getLocale($request))->toBe('zh_Hant_TW');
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
