<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use TooInfinity\Lingua\Contracts\LocaleResolverInterface;
use TooInfinity\Lingua\Exceptions\MalformedTranslationFileException;
use TooInfinity\Lingua\Exceptions\UnsupportedLocaleException;
use TooInfinity\Lingua\Lingua;
use TooInfinity\Lingua\Support\TranslationDrivers\PhpTranslationDriver;

beforeEach(function (): void {
    $this->lingua = app(Lingua::class);
});

describe('getLocale', function (): void {
    it('returns default locale when session is empty', function (): void {
        expect($this->lingua->getLocale())->toBe('en');
    });

    it('returns locale from session when set', function (): void {
        session()->put('lingua.locale', 'fr');

        expect($this->lingua->getLocale())->toBe('fr');
    });

    it('uses custom session key from config', function (): void {
        config([
            'lingua.resolvers.session.key' => 'custom.locale.key',
            'lingua.locales' => ['en', 'de'],
        ]);
        session()->put('custom.locale.key', 'de');

        expect($this->lingua->getLocale())->toBe('de');
    });

    it('uses lingua default config over app locale', function (): void {
        config(['lingua.default' => 'es']);
        config(['app.locale' => 'en']);

        expect($this->lingua->getLocale())->toBe('es');
    });

    it('throws when configured default locale is unsupported', function (): void {
        config(['lingua.default' => 'de']);

        expect(fn () => $this->lingua->getLocale())
            ->toThrow(UnsupportedLocaleException::class);
    });

    it('throws when app locale fallback is unsupported even if a resolver matches', function (): void {
        config([
            'lingua.default' => null,
            'lingua.locales' => ['en', 'fr'],
            'app.locale' => 'de',
        ]);
        session()->put('lingua.locale', 'fr');

        $lingua = new Lingua($this->app);

        expect(fn (): string => $lingua->getLocale())
            ->toThrow(UnsupportedLocaleException::class);
    });

    it('falls back to app locale when lingua default is null', function (): void {
        config([
            'lingua.default' => null,
            'lingua.locales' => ['en', 'fr', 'es', 'pt'],
            'app.locale' => 'pt',
        ]);
        $lingua = new Lingua($this->app);

        expect($lingua->getLocale())->toBe('pt');
    });

    it('returns normalized default locale when default is hyphenated', function (): void {
        config([
            'lingua.default' => 'en-US',
            'lingua.locales' => ['en-US', 'fr', 'es'],
            'app.locale' => 'en',
        ]);

        expect($this->lingua->getLocale())->toBe('en_US');
    });

    it('returns normalized app locale when default is null and app locale is hyphenated', function (): void {
        config([
            'lingua.default' => null,
            'lingua.locales' => ['en', 'fr', 'es', 'pt-BR'],
            'app.locale' => 'pt-BR',
        ]);
        $lingua = new Lingua($this->app);

        expect($lingua->getLocale())->toBe('pt_BR');
    });
});

describe('setLocale', function (): void {
    it('stores locale in session', function (): void {
        config(['lingua.locales' => ['en', 'fr', 'de']]);

        $this->lingua->setLocale('fr');

        expect(session()->get('lingua.locale'))->toBe('fr');
    });

    it('queues locale cookie when persist_on_set is enabled', function (): void {
        config([
            'lingua.locales' => ['en', 'fr'],
            'lingua.resolvers.cookie.persist_on_set' => true,
            'lingua.resolvers.cookie.key' => 'lingua_locale',
            'lingua.resolvers.cookie.ttl_minutes' => 120,
        ]);

        $this->lingua->setLocale('fr');

        $queued = app('cookie')->getQueuedCookies();

        $cookie = collect($queued)->first(fn ($item): bool => $item->getName() === 'lingua_locale');

        expect($cookie)->not->toBeNull()
            ->and($cookie->getValue())->toBe('fr')
            ->and($cookie->getExpiresTime())->toBeGreaterThan(time());
    });

    it('sets app locale', function (): void {
        config(['lingua.locales' => ['en', 'fr', 'de']]);

        $this->lingua->setLocale('de');

        expect(app()->getLocale())->toBe('de');
    });

    it('uses custom session key from config', function (): void {
        config(['lingua.resolvers.session.key' => 'my.custom.key']);
        config(['lingua.locales' => ['en', 'it']]);

        $this->lingua->setLocale('it');

        expect(session()->get('my.custom.key'))->toBe('it');
    });

    it('throws exception for unsupported locale', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);

        $this->lingua->setLocale('invalid');
    })->throws(UnsupportedLocaleException::class, 'Locale "invalid" is not supported');

    it('normalizes locale before storing', function (): void {
        config(['lingua.locales' => ['en_US', 'fr']]);

        $this->lingua->setLocale('en-us');

        expect(session()->get('lingua.locale'))->toBe('en_US');
        expect(app()->getLocale())->toBe('en_US');
    });

    it('normalizes hyphenated locale to underscore format', function (): void {
        config(['lingua.locales' => ['pt_BR']]);

        $this->lingua->setLocale('pt-BR');

        expect(session()->get('lingua.locale'))->toBe('pt_BR');
    });

    it('normalizes case for locale with region', function (): void {
        config(['lingua.locales' => ['en_US']]);

        $this->lingua->setLocale('EN-US');

        expect(session()->get('lingua.locale'))->toBe('en_US');
    });

    it('preserves canonical script and region casing when setting locale', function (): void {
        config(['lingua.locales' => ['zh_Hant_TW']]);

        $this->lingua->setLocale('ZH-hANT-tw');

        expect(session()->get('lingua.locale'))->toBe('zh_Hant_TW')
            ->and(app()->getLocale())->toBe('zh_Hant_TW');
    });

    it('trims whitespace from locale', function (): void {
        config(['lingua.locales' => ['fr']]);

        $this->lingua->setLocale('  fr  ');

        expect(session()->get('lingua.locale'))->toBe('fr');
    });
});

describe('normalizeLocale', function (): void {
    it('converts hyphens to underscores', function (): void {
        expect($this->lingua->normalizeLocale('en-US'))->toBe('en_US');
    });

    it('lowercases simple locale', function (): void {
        expect($this->lingua->normalizeLocale('FR'))->toBe('fr');
    });

    it('normalizes case for locale with region', function (): void {
        expect($this->lingua->normalizeLocale('EN-us'))->toBe('en_US');
        expect($this->lingua->normalizeLocale('pt-br'))->toBe('pt_BR');
    });

    it('uses BCP-47 casing for script and region subtags', function (): void {
        expect($this->lingua->normalizeLocale('zh-Hant'))->toBe('zh_Hant')
            ->and($this->lingua->normalizeLocale('SR-lATN'))->toBe('sr_Latn')
            ->and($this->lingua->normalizeLocale('ZH-hANT-tw'))->toBe('zh_Hant_TW')
            ->and($this->lingua->normalizeLocale('zh-cmn-HANT-tw'))->toBe('zh_cmn_Hant_TW')
            ->and($this->lingua->normalizeLocale('en-US-POSIX'))->toBe('en_US_posix')
            ->and($this->lingua->normalizeLocale('zh_Hant_TW'))->toBe('zh_Hant_TW');
    });

    it('trims whitespace', function (): void {
        expect($this->lingua->normalizeLocale('  en  '))->toBe('en');
    });

    it('handles already normalized locale', function (): void {
        expect($this->lingua->normalizeLocale('en_US'))->toBe('en_US');
        expect($this->lingua->normalizeLocale('fr'))->toBe('fr');
    });
});

describe('validateLocale', function (): void {
    it('passes for supported locale', function (): void {
        config(['lingua.locales' => ['en', 'fr', 'de']]);

        $this->lingua->validateLocale('fr');

        expect(true)->toBeTrue(); // No exception thrown
    });

    it('throws exception for unsupported locale', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);

        $this->lingua->validateLocale('invalid');
    })->throws(UnsupportedLocaleException::class);

    it('includes supported locales in error message', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);

        try {
            $this->lingua->validateLocale('de');
        } catch (UnsupportedLocaleException $unsupportedLocaleException) {
            expect($unsupportedLocaleException->getMessage())->toContain('en, fr');
            expect($unsupportedLocaleException->getLocale())->toBe('de');
            expect($unsupportedLocaleException->getSupportedLocales())->toBe(['en', 'fr']);
        }
    });

    it('matches normalized versions of supported locales', function (): void {
        config(['lingua.locales' => ['en-US', 'pt-BR']]);

        // Should not throw - normalized versions should match
        $this->lingua->validateLocale('en_US');

        expect(true)->toBeTrue();
    });
});

describe('isLocaleSupported', function (): void {
    it('returns true for supported locale', function (): void {
        config(['lingua.locales' => ['en', 'fr', 'de']]);

        expect($this->lingua->isLocaleSupported('fr'))->toBeTrue();
    });

    it('returns false for unsupported locale', function (): void {
        config(['lingua.locales' => ['en', 'fr']]);

        expect($this->lingua->isLocaleSupported('invalid'))->toBeFalse();
    });

    it('handles locale variations', function (): void {
        config(['lingua.locales' => ['en_US']]);

        expect($this->lingua->isLocaleSupported('en-US'))->toBeTrue();
        expect($this->lingua->isLocaleSupported('EN-us'))->toBeTrue();
    });

    it('matches script locale variations against configured locales', function (): void {
        config(['lingua.locales' => ['zh-Hant', 'sr_Latn_TW']]);

        expect($this->lingua->isLocaleSupported('ZH-hANT'))->toBeTrue()
            ->and($this->lingua->isLocaleSupported('sr-latn-tw'))->toBeTrue();
    });
});

describe('supportedLocales', function (): void {
    it('returns configured locales', function (): void {
        config(['lingua.locales' => ['en', 'fr', 'de']]);

        expect($this->lingua->supportedLocales())->toBe(['en', 'fr', 'de']);
    });

    it('returns single locale array', function (): void {
        config(['lingua.locales' => ['es']]);

        expect($this->lingua->supportedLocales())->toBe(['es']);
    });

    it('returns empty array when configured as empty', function (): void {
        config(['lingua.locales' => []]);

        expect($this->lingua->supportedLocales())->toBe([]);
    });

    it('returns normalized locales when configured with hyphens', function (): void {
        config(['lingua.locales' => ['en-US', 'pt-BR']]);

        expect($this->lingua->supportedLocales())->toBe(['en_US', 'pt_BR']);
    });

    it('returns script and region subtags in canonical casing', function (): void {
        config(['lingua.locales' => ['ZH-hANT', 'sr-latn-tw']]);

        expect($this->lingua->supportedLocales())->toBe(['zh_Hant', 'sr_Latn_TW']);
    });
});

describe('translations', function (): void {
    it('returns empty array when lang directory does not exist', function (): void {
        expect($this->lingua->translations())->toBe([]);
    });

    it('loads php translation files for current locale', function (): void {
        $langPath = lang_path('en');
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/messages.php', '<?php return ["welcome" => "Welcome!"];');

        $translations = $this->lingua->translations();

        expect($translations)->toHaveKey('messages')
            ->and($translations['messages'])->toBe(['welcome' => 'Welcome!']);

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('preserves JSON-compatible values in PHP translation payloads', function (): void {
        $langPath = lang_path('en');
        File::ensureDirectoryExists($langPath);

        $translations = [
            'welcome' => 'Welcome',
            'quantity' => 2,
            'enabled' => true,
            'nullable' => null,
            'items' => ['first', 'second'],
            'nestedItems' => [['label' => 'first']],
        ];
        File::put($langPath.'/messages.php', '<?php return '.var_export($translations, true).';');

        try {
            expect($this->lingua->payload()['translations']['messages'])->toBe($translations);
        } finally {
            File::deleteDirectory(lang_path());
        }
    });

    it('loads multiple translation files', function (): void {
        $langPath = lang_path('en');
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/auth.php', '<?php return ["failed" => "Invalid credentials"];');
        File::put($langPath.'/validation.php', '<?php return ["required" => "This field is required"];');

        $translations = $this->lingua->translations();

        expect($translations)
            ->toHaveKey('auth')
            ->toHaveKey('validation')
            ->and($translations['auth']['failed'])->toBe('Invalid credentials')
            ->and($translations['validation']['required'])->toBe('This field is required');

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('ignores non-php files', function (): void {
        $langPath = lang_path('en');
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/messages.php', '<?php return ["hello" => "Hello"];');
        File::put($langPath.'/readme.txt', 'This is a readme');
        File::put($langPath.'/data.json', '{"key": "value"}');

        $translations = $this->lingua->translations();

        expect($translations)
            ->toHaveKey('messages')
            ->not->toHaveKey('readme')
            ->not->toHaveKey('data');

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('loads translations for the current locale', function (): void {
        // Setup French translations
        $frPath = lang_path('fr');
        File::ensureDirectoryExists($frPath);
        File::put($frPath.'/messages.php', '<?php return ["welcome" => "Bienvenue!"];');

        // Set locale to French
        $this->lingua->setLocale('fr');

        $translations = $this->lingua->translations();

        expect($translations['messages']['welcome'])->toBe('Bienvenue!');

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('loads PHP translation files from canonical script and region paths', function (): void {
        config(['lingua.locales' => ['en', 'zh-Hant-TW']]);
        $localePath = lang_path('zh_Hant_TW');
        File::ensureDirectoryExists($localePath);
        File::put($localePath.'/messages.php', '<?php return ["welcome" => "歡迎!"];');

        $this->lingua->setLocale('zh-hant-tw');
        $translations = $this->lingua->translations();

        expect($translations['messages']['welcome'])->toBe('歡迎!');

        File::deleteDirectory(lang_path());
    });

    it('loads json translations when driver is set to json', function (): void {
        config(['lingua.translation_driver' => 'json']);

        $langPath = lang_path();
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/en.json', json_encode([
            'Welcome' => 'Welcome!',
            'Hello' => 'Hello, World!',
        ]));

        $translations = $this->lingua->translations();

        expect($translations)
            ->toHaveKey('Welcome')
            ->toHaveKey('Hello')
            ->and($translations['Welcome'])->toBe('Welcome!')
            ->and($translations['Hello'])->toBe('Hello, World!');

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('converts nested json objects to arrays', function (): void {
        config(['lingua.translation_driver' => 'json']);

        $langPath = lang_path();
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/en.json', json_encode([
            'auth' => [
                'login' => 'Login',
                'labels' => ['submit' => 'Sign in'],
                'items' => [['name' => 'one']],
            ],
            'flat' => 'Flat',
        ]));

        $translations = $this->lingua->translations();

        expect($translations['auth'])->toBe([
            'login' => 'Login',
            'labels' => ['submit' => 'Sign in'],
            'items' => [['name' => 'one']],
        ])->and($translations['auth']['login'])->toBe('Login')
            ->and($translations['flat'])->toBe('Flat');

        File::deleteDirectory(lang_path());
    });

    it('returns empty array when json file does not exist', function (): void {
        config(['lingua.translation_driver' => 'json']);

        $translations = $this->lingua->translations();

        expect($translations)->toBe([]);
    });

    it('loads json translations for the current locale', function (): void {
        config(['lingua.translation_driver' => 'json']);

        $langPath = lang_path();
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/fr.json', json_encode([
            'Welcome' => 'Bienvenue!',
            'Goodbye' => 'Au revoir!',
        ]));

        // Set locale to French
        $this->lingua->setLocale('fr');

        $translations = $this->lingua->translations();

        expect($translations['Welcome'])->toBe('Bienvenue!')
            ->and($translations['Goodbye'])->toBe('Au revoir!');

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('throws for malformed json content identifying the translation file', function (): void {
        config(['lingua.translation_driver' => 'json']);

        $langPath = lang_path();
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/en.json', 'invalid json content');

        expect(fn () => $this->lingua->translations())
            ->toThrow(
                MalformedTranslationFileException::class,
                'Malformed translation file "'.$langPath.DIRECTORY_SEPARATOR.'en.json":',
            );

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('returns empty array for a valid empty json object', function (): void {
        config(['lingua.translation_driver' => 'json']);

        $langPath = lang_path();
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/en.json', '{}');

        $translations = $this->lingua->translations();

        expect($translations)->toBe([]);

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('throws for an empty json array payload instead of a key-value object', function (): void {
        config(['lingua.translation_driver' => 'json']);

        $langPath = lang_path();
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/en.json', '[]');

        expect(fn () => $this->lingua->translations())
            ->toThrow(MalformedTranslationFileException::class);

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('throws for a json array payload instead of a key-value object', function (): void {
        config(['lingua.translation_driver' => 'json']);

        $langPath = lang_path();
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/en.json', json_encode(['Hello', 'World']));

        expect(fn () => $this->lingua->translations())
            ->toThrow(MalformedTranslationFileException::class);

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('throws for a scalar json value instead of a key-value object', function (): void {
        config(['lingua.translation_driver' => 'json']);

        $langPath = lang_path();
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/en.json', '42');

        expect(fn () => $this->lingua->translations())
            ->toThrow(MalformedTranslationFileException::class);

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('throws for null instead of a json translation object', function (): void {
        config(['lingua.translation_driver' => 'json']);

        $langPath = lang_path();
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/en.json', 'null');

        expect(fn () => $this->lingua->translations())
            ->toThrow(MalformedTranslationFileException::class);

        File::deleteDirectory(lang_path());
    });

    it('defaults to php driver when translation_driver is not set', function (): void {
        // Ensure the config key doesn't exist
        config(['lingua.translation_driver' => null]);

        $langPath = lang_path('en');
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/messages.php', '<?php return ["test" => "PHP Driver Works"];');

        $translations = $this->lingua->translations();

        expect($translations)->toHaveKey('messages')
            ->and($translations['messages']['test'])->toBe('PHP Driver Works');

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('uses php driver for unknown driver values', function (): void {
        config(['lingua.translation_driver' => 'unknown']);

        $langPath = lang_path('en');
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/messages.php', '<?php return ["test" => "Fallback Works"];');

        $translations = $this->lingua->translations();

        expect($translations)->toHaveKey('messages')
            ->and($translations['messages']['test'])->toBe('Fallback Works');

        // Cleanup
        File::deleteDirectory(lang_path());
    });
});

describe('fallback', function (): void {
    it('loads PHP fallback translations from normalized default locale files', function (): void {
        config([
            'lingua.locales' => ['en_US', 'fr'],
            'lingua.default' => 'en-US',
        ]);

        $defaultLangPath = lang_path('en_US');
        File::ensureDirectoryExists($defaultLangPath);
        File::put($defaultLangPath.'/messages.php', '<?php return ["welcome" => "Welcome!", "bye" => "Goodbye!"];');
        File::put($defaultLangPath.'/auth.php', '<?php return ["login" => "Login", "logout" => "Logout", "labels" => ["cancel" => "Cancel", "save" => "Save"]];');

        $frLangPath = lang_path('fr');
        File::ensureDirectoryExists($frLangPath);
        File::put($frLangPath.'/messages.php', '<?php return ["welcome" => "Bienvenue!"];');
        File::put($frLangPath.'/auth.php', '<?php return ["login" => "Connexion", "labels" => ["save" => "Enregistrer"]];');

        $this->lingua->setLocale('fr');

        $translations = $this->lingua->translations();

        expect($translations['messages']['welcome'])->toBe('Bienvenue!')
            ->and($translations['messages']['bye'])->toBe('Goodbye!')
            ->and($translations['auth'])->toBe([
                'login' => 'Connexion',
                'logout' => 'Logout',
                'labels' => ['cancel' => 'Cancel', 'save' => 'Enregistrer'],
            ]);

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('loads JSON fallback translations from normalized default locale file', function (): void {
        config([
            'lingua.locales' => ['en_US', 'fr'],
            'lingua.default' => 'en-US',
            'lingua.translation_driver' => 'json',
        ]);

        $langPath = lang_path();
        File::ensureDirectoryExists($langPath);
        File::put($langPath.'/en_US.json', json_encode([
            'Welcome' => 'Welcome!',
            'Bye' => 'Goodbye!',
            'auth' => [
                'login' => 'Login',
                'logout' => 'Logout',
                'labels' => ['cancel' => 'Cancel', 'save' => 'Save'],
            ],
        ]));
        File::put($langPath.'/fr.json', json_encode([
            'Welcome' => 'Bienvenue!',
            'auth' => [
                'login' => 'Connexion',
                'labels' => ['save' => 'Enregistrer'],
            ],
        ]));

        $this->lingua->setLocale('fr');

        $translations = $this->lingua->translations();

        expect($translations['Welcome'])->toBe('Bienvenue!')
            ->and($translations['Bye'])->toBe('Goodbye!')
            ->and($translations['auth'])->toBe([
                'login' => 'Connexion',
                'logout' => 'Logout',
                'labels' => ['cancel' => 'Cancel', 'save' => 'Enregistrer'],
            ]);

        // Cleanup
        File::deleteDirectory(lang_path());
    });

    it('ignores fallback chain entries configured for other locales', function (): void {
        config([
            'lingua.locales' => ['en', 'fr', 'de', 'fr_CA'],
            'lingua.default' => 'en',
            'lingua.fallbacks' => [
                'de' => ['en'],
                'fr_CA' => ['fr'],
            ],
        ]);

        File::ensureDirectoryExists(lang_path('fr_CA'));
        File::ensureDirectoryExists(lang_path('fr'));
        File::ensureDirectoryExists(lang_path('en'));
        File::put(lang_path('fr_CA').'/messages.php', '<?php return ["welcome" => "Bienvenue!"];');
        File::put(lang_path('fr').'/messages.php', '<?php return ["bye" => "Au revoir!"];');
        File::put(lang_path('en').'/messages.php', '<?php return ["hello" => "Hello!"];');

        $this->lingua->setLocale('fr-CA');

        $translations = $this->lingua->translations();

        expect($translations['messages']['welcome'])->toBe('Bienvenue!')
            ->and($translations['messages']['bye'])->toBe('Au revoir!')
            ->and($translations['messages']['hello'])->toBe('Hello!');

        File::deleteDirectory(lang_path());
    });

    it('uses the default locale as the terminal fallback when no chain is configured', function (): void {
        config([
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
            'lingua.fallbacks' => [],
        ]);

        File::ensureDirectoryExists(lang_path('en'));
        File::ensureDirectoryExists(lang_path('fr'));
        File::put(lang_path('en').'/messages.php', '<?php return ["welcome" => "Welcome!", "bye" => "Goodbye!"];');
        File::put(lang_path('fr').'/messages.php', '<?php return ["welcome" => "Bienvenue!"];');

        $this->lingua->setLocale('fr');

        $translations = $this->lingua->translations();

        expect($translations['messages']['welcome'])->toBe('Bienvenue!')
            ->and($translations['messages']['bye'])->toBe('Goodbye!');

        File::deleteDirectory(lang_path());
    });

    it('resolves a direct fallback from the configured chain in the PHP driver', function (): void {
        config([
            'lingua.locales' => ['en', 'fr', 'fr_CA'],
            'lingua.default' => 'en',
            'lingua.fallbacks' => ['fr_CA' => ['fr']],
        ]);

        File::ensureDirectoryExists(lang_path('fr_CA'));
        File::ensureDirectoryExists(lang_path('fr'));
        File::ensureDirectoryExists(lang_path('en'));
        File::put(lang_path('fr_CA').'/messages.php', '<?php return ["welcome" => "Bienvenue!"];');
        File::put(lang_path('fr').'/messages.php', '<?php return ["welcome" => "Bienvenue!", "bye" => "Au revoir!"];');
        File::put(lang_path('en').'/messages.php', '<?php return ["welcome" => "Welcome!", "bye" => "Goodbye!"];');

        $this->lingua->setLocale('fr-CA');

        $translations = $this->lingua->translations();

        expect($translations['messages']['welcome'])->toBe('Bienvenue!')
            ->and($translations['messages']['bye'])->toBe('Au revoir!');

        File::deleteDirectory(lang_path());
    });

    it('falls through multiple configured fallbacks until a key is resolvable', function (): void {
        config([
            'lingua.locales' => ['en', 'fr', 'fr_CA'],
            'lingua.default' => 'en',
            'lingua.fallbacks' => ['fr_CA' => ['fr', 'en']],
        ]);

        File::ensureDirectoryExists(lang_path('fr_CA'));
        File::ensureDirectoryExists(lang_path('fr'));
        File::ensureDirectoryExists(lang_path('en'));
        File::put(lang_path('fr_CA').'/messages.php', '<?php return ["welcome" => "Bienvenue!"];');
        File::put(lang_path('fr').'/messages.php', '<?php return ["bye" => "Au revoir!"];');
        File::put(lang_path('en').'/messages.php', '<?php return ["hello" => "Hello!", "bye" => "Goodbye!"];');

        $this->lingua->setLocale('fr-CA');

        $translations = $this->lingua->translations();

        expect($translations['messages']['welcome'])->toBe('Bienvenue!')
            ->and($translations['messages']['bye'])->toBe('Au revoir!')
            ->and($translations['messages']['hello'])->toBe('Hello!');

        File::deleteDirectory(lang_path());
    });

    it('keeps current-locale values in precedence over every fallback in the chain', function (): void {
        config([
            'lingua.locales' => ['en', 'fr', 'fr_CA'],
            'lingua.default' => 'en',
            'lingua.fallbacks' => ['fr_CA' => ['fr', 'en']],
        ]);

        File::ensureDirectoryExists(lang_path('fr_CA'));
        File::ensureDirectoryExists(lang_path('fr'));
        File::ensureDirectoryExists(lang_path('en'));
        File::put(lang_path('fr_CA').'/messages.php', '<?php return ["welcome" => "Bienvenue!"];');
        File::put(lang_path('fr').'/messages.php', '<?php return ["welcome" => "Salut!", "bye" => "Au revoir!"];');
        File::put(lang_path('en').'/messages.php', '<?php return ["welcome" => "Welcome!", "bye" => "Goodbye!"];');

        $this->lingua->setLocale('fr-CA');

        $translations = $this->lingua->translations();

        expect($translations['messages']['welcome'])->toBe('Bienvenue!')
            ->and($translations['messages']['bye'])->toBe('Au revoir!');

        File::deleteDirectory(lang_path());
    });

    it('does not loop forever on a circular fallback chain', function (): void {
        config([
            'lingua.locales' => ['en', 'fr', 'fr_CA'],
            'lingua.default' => 'en',
            'lingua.fallbacks' => [
                'fr_CA' => ['fr'],
                'fr' => ['fr_CA'],
            ],
        ]);

        File::ensureDirectoryExists(lang_path('fr_CA'));
        File::ensureDirectoryExists(lang_path('fr'));
        File::ensureDirectoryExists(lang_path('en'));
        File::put(lang_path('fr_CA').'/messages.php', '<?php return ["welcome" => "Bienvenue!"];');
        File::put(lang_path('fr').'/messages.php', '<?php return ["bye" => "Au revoir!"];');
        File::put(lang_path('en').'/messages.php', '<?php return ["welcome" => "Welcome!", "bye" => "Goodbye!"];');

        $this->lingua->setLocale('fr-CA');

        $translations = $this->lingua->translations();

        expect($translations['messages']['welcome'])->toBe('Bienvenue!')
            ->and($translations['messages']['bye'])->toBe('Au revoir!');

        File::deleteDirectory(lang_path());
    });

    it('appends the default locale as the terminal fallback when it is not in the chain', function (): void {
        config([
            'lingua.locales' => ['en', 'fr', 'fr_CA'],
            'lingua.default' => 'en',
            'lingua.fallbacks' => ['fr_CA' => ['fr']],
        ]);

        File::ensureDirectoryExists(lang_path('fr_CA'));
        File::ensureDirectoryExists(lang_path('fr'));
        File::ensureDirectoryExists(lang_path('en'));
        File::put(lang_path('fr_CA').'/messages.php', '<?php return ["welcome" => "Bienvenue!"];');
        File::put(lang_path('fr').'/messages.php', '<?php return ["bye" => "Au revoir!"];');
        File::put(lang_path('en').'/messages.php', '<?php return ["hello" => "Hello!"];');

        $this->lingua->setLocale('fr-CA');

        $translations = $this->lingua->translations();

        expect($translations['messages']['welcome'])->toBe('Bienvenue!')
            ->and($translations['messages']['bye'])->toBe('Au revoir!')
            ->and($translations['messages']['hello'])->toBe('Hello!');

        File::deleteDirectory(lang_path());
    });

    it('does not duplicate the default locale when it is already in the chain', function (): void {
        config([
            'lingua.locales' => ['en', 'fr', 'fr_CA'],
            'lingua.default' => 'en',
            'lingua.fallbacks' => ['fr_CA' => ['fr', 'en']],
        ]);

        File::ensureDirectoryExists(lang_path('fr_CA'));
        File::ensureDirectoryExists(lang_path('fr'));
        File::ensureDirectoryExists(lang_path('en'));
        File::put(lang_path('fr_CA').'/messages.php', '<?php return ["welcome" => "Bienvenue!"];');
        File::put(lang_path('fr').'/messages.php', '<?php return ["bye" => "Au revoir!"];');
        File::put(lang_path('en').'/messages.php', '<?php return ["hello" => "Hello!", "bye" => "Goodbye!"];');

        $this->lingua->setLocale('fr-CA');

        $translations = $this->lingua->translations();

        expect($translations['messages']['welcome'])->toBe('Bienvenue!')
            ->and($translations['messages']['bye'])->toBe('Au revoir!')
            ->and($translations['messages']['hello'])->toBe('Hello!');

        File::deleteDirectory(lang_path());
    });

    it('applies the same fallback chain to the JSON driver', function (): void {
        config([
            'lingua.locales' => ['en', 'fr', 'fr_CA'],
            'lingua.default' => 'en',
            'lingua.translation_driver' => 'json',
            'lingua.fallbacks' => ['fr_CA' => ['fr']],
        ]);

        File::ensureDirectoryExists(lang_path());
        File::put(lang_path('fr_CA.json'), json_encode(['welcome' => 'Bienvenue!']));
        File::put(lang_path('fr.json'), json_encode(['welcome' => 'Bienvenue!', 'bye' => 'Au revoir!']));
        File::put(lang_path('en.json'), json_encode(['welcome' => 'Welcome!', 'bye' => 'Goodbye!']));

        $this->lingua->setLocale('fr-CA');

        $translations = $this->lingua->translations();

        expect($translations['welcome'])->toBe('Bienvenue!')
            ->and($translations['bye'])->toBe('Au revoir!');

        File::deleteDirectory(lang_path());
    });

    it('normalizes hyphenated fallback chain keys and values to match the active locale', function (): void {
        config([
            'lingua.locales' => ['en', 'fr', 'fr_CA'],
            'lingua.default' => 'en',
            'lingua.fallbacks' => ['fr-CA' => ['fr', 'en']],
        ]);

        File::ensureDirectoryExists(lang_path('fr_CA'));
        File::ensureDirectoryExists(lang_path('fr'));
        File::ensureDirectoryExists(lang_path('en'));
        File::put(lang_path('fr_CA').'/messages.php', '<?php return ["welcome" => "Bienvenue!"];');
        File::put(lang_path('fr').'/messages.php', '<?php return ["bye" => "Au revoir!"];');
        File::put(lang_path('en').'/messages.php', '<?php return ["hello" => "Hello!"];');

        $this->lingua->setLocale('fr-CA');

        $translations = $this->lingua->translations();

        expect($translations['messages']['welcome'])->toBe('Bienvenue!')
            ->and($translations['messages']['bye'])->toBe('Au revoir!')
            ->and($translations['messages']['hello'])->toBe('Hello!');

        File::deleteDirectory(lang_path());
    });
});

describe('payload', function (): void {
    it('returns the public payload for the current locale', function (): void {
        config(['lingua.locales' => ['en', 'fr', 'ar']]);
        File::ensureDirectoryExists(lang_path('en'));
        File::ensureDirectoryExists(lang_path('ar'));
        File::put(lang_path('en').'/messages.php', '<?php return ["welcome" => "Welcome", "fallback" => "Default"];');
        File::put(lang_path('ar').'/messages.php', '<?php return ["welcome" => "مرحبا"];');
        $this->lingua->setLocale('ar');

        try {
            $payload = $this->lingua->payload();

            expect($payload)->toBe([
                'locale' => 'ar',
                'locales' => ['en', 'fr', 'ar'],
                'translations' => [
                    'messages' => ['welcome' => 'مرحبا', 'fallback' => 'Default'],
                ],
                'direction' => $this->lingua->getDirection(),
                'isRtl' => $this->lingua->isRtl(),
                'localeMetadata' => [
                    'en' => [
                        'displayName' => 'en',
                        'nativeName' => 'en',
                        'direction' => 'ltr',
                    ],
                    'fr' => [
                        'displayName' => 'fr',
                        'nativeName' => 'fr',
                        'direction' => 'ltr',
                    ],
                    'ar' => [
                        'displayName' => 'ar',
                        'nativeName' => 'ar',
                        'direction' => 'rtl',
                    ],
                ],
                'localeSwitchEndpoint' => '/locale',
            ])
                ->and($payload['direction'])->toBe('rtl')
                ->and($payload['isRtl'])->toBeTrue()
                ->and($payload['localeMetadata']['ar']['direction'])->toBe('rtl');
        } finally {
            File::deleteDirectory(lang_path());
        }
    });

    it('limits groups and omits excluded groups without changing server translations', function (): void {
        config(['lingua.excluded_groups' => ['internal']]);
        File::ensureDirectoryExists(lang_path('en'));
        File::put(lang_path('en/dashboard.php'), '<?php return ["title" => "Dashboard"];');
        File::put(lang_path('en/internal.php'), '<?php return ["token" => "Private"];');

        try {
            expect($this->lingua->payload(['dashboard', 'internal'])['translations'])
                ->toBe(['dashboard' => ['title' => 'Dashboard']])
                ->and($this->lingua->payload([])['translations'])->toBe([])
                ->and($this->lingua->translations())->toHaveKey('internal');
        } finally {
            File::deleteDirectory(lang_path());
        }
    });

    it('does not load an excluded group requested for a limited payload', function (): void {
        config(['lingua.excluded_groups' => ['internal']]);
        File::ensureDirectoryExists(lang_path('en'));
        File::put(lang_path('en/internal.php'), '<?php throw new RuntimeException("Excluded group was loaded");');

        try {
            expect($this->lingua->payload(['internal'])['translations'])->toBe([]);
        } finally {
            File::deleteDirectory(lang_path());
        }
    });
});

describe('localeMetadata', function (): void {
    it('returns defaulted metadata for all supported locales when none is configured', function (): void {
        config(['lingua.locales' => ['en', 'fr', 'ar']]);

        $metadata = $this->lingua->localeMetadata();

        expect($metadata)->toHaveKeys(['en', 'fr', 'ar'])
            ->and($metadata['en'])->toBe([
                'displayName' => 'en',
                'nativeName' => 'en',
                'direction' => 'ltr',
            ])
            ->and($metadata['fr'])->toBe([
                'displayName' => 'fr',
                'nativeName' => 'fr',
                'direction' => 'ltr',
            ])
            ->and($metadata['ar'])->toBe([
                'displayName' => 'ar',
                'nativeName' => 'ar',
                'direction' => 'rtl',
            ]);
    });

    it('uses configured metadata for supported locales', function (): void {
        config([
            'lingua.locales' => ['en', 'ar'],
            'lingua.locale_metadata' => [
                'en' => [
                    'display_name' => 'English',
                    'native_name' => 'English',
                    'direction' => 'ltr',
                ],
                'ar' => [
                    'display_name' => 'Arabic',
                    'native_name' => 'العربية',
                    'direction' => 'rtl',
                ],
            ],
        ]);

        $metadata = $this->lingua->localeMetadata();

        expect($metadata)->toBe([
            'en' => [
                'displayName' => 'English',
                'nativeName' => 'English',
                'direction' => 'ltr',
            ],
            'ar' => [
                'displayName' => 'Arabic',
                'nativeName' => 'العربية',
                'direction' => 'rtl',
            ],
        ]);
    });

    it('applies documented defaults for omitted metadata fields', function (): void {
        config([
            'lingua.locales' => ['fr'],
            'lingua.locale_metadata' => [
                'fr' => [
                    'display_name' => 'French',
                ],
            ],
        ]);

        $metadata = $this->lingua->localeMetadata();

        expect($metadata['fr'])->toBe([
            'displayName' => 'French',
            'nativeName' => 'fr',
            'direction' => 'ltr',
        ]);
    });

    it('falls back to defaults when metadata values are not strings', function (): void {
        config([
            'lingua.locales' => ['en'],
            'lingua.locale_metadata' => [
                'en' => [
                    'display_name' => 123,
                    'native_name' => null,
                    'direction' => 'invalid',
                ],
            ],
        ]);

        $metadata = $this->lingua->localeMetadata();

        expect($metadata['en'])->toBe([
            'displayName' => 'en',
            'nativeName' => 'en',
            'direction' => 'ltr',
        ]);
    });

    it('ignores metadata entries for unsupported locales', function (): void {
        config([
            'lingua.locales' => ['en'],
            'lingua.locale_metadata' => [
                'en' => ['display_name' => 'English'],
                'de' => ['display_name' => 'Deutsch'],
            ],
        ]);

        $metadata = $this->lingua->localeMetadata();

        expect($metadata)->toHaveKeys(['en'])
            ->and($metadata)->not->toHaveKey('de')
            ->and($metadata['en']['displayName'])->toBe('English');
    });

    it('normalizes hyphenated metadata keys to match supported locales', function (): void {
        config([
            'lingua.locales' => ['en_US', 'fr_FR'],
            'lingua.locale_metadata' => [
                'en-US' => ['display_name' => 'English'],
                'fr-FR' => ['native_name' => 'français'],
            ],
        ]);

        $metadata = $this->lingua->localeMetadata();

        expect($metadata)->toHaveKeys(['en_US', 'fr_FR'])
            ->and($metadata['en_US']['displayName'])->toBe('English')
            ->and($metadata['en_US']['nativeName'])->toBe('en_US')
            ->and($metadata['fr_FR']['nativeName'])->toBe('français')
            ->and($metadata['fr_FR']['displayName'])->toBe('fr_FR');
    });

    it('derives direction defaults from rtl_locales matching direction and isRtl', function (): void {
        config([
            'lingua.locales' => ['en', 'ar'],
            'lingua.rtl_locales' => ['ar'],
        ]);

        $metadata = $this->lingua->localeMetadata();

        expect($metadata['en']['direction'])->toBe('ltr')
            ->and($metadata['ar']['direction'])->toBe('rtl')
            ->and($this->lingua->isRtl('en'))->toBeFalse()
            ->and($this->lingua->isRtl('ar'))->toBeTrue();
    });

    it('honors an explicit LTR-to-RTL direction override and stays consistent', function (): void {
        // English is not configured as RTL; an explicit rtl metadata direction
        // is honored for metadata, direction, and isRtl alike.
        config([
            'lingua.locales' => ['en'],
            'lingua.rtl_locales' => [],
            'lingua.locale_metadata' => [
                'en' => ['direction' => 'rtl'],
            ],
        ]);
        $this->lingua->setLocale('en');

        $payload = $this->lingua->payload();
        $metadata = $this->lingua->localeMetadata();

        expect($metadata['en']['direction'])->toBe('rtl')
            ->and($payload['localeMetadata']['en']['direction'])->toBe('rtl')
            ->and($payload['direction'])->toBe('rtl')
            ->and($payload['isRtl'])->toBeTrue();
    });

    it('honors an explicit direction override in getDirection and isRtl', function (): void {
        // English is not configured as RTL; an explicit rtl metadata direction
        // flips the public direction methods too.
        config([
            'lingua.locales' => ['en'],
            'lingua.locale_metadata' => [
                'en' => ['direction' => 'rtl'],
            ],
        ]);

        expect($this->lingua->getDirection('en'))->toBe('rtl')
            ->and($this->lingua->isRtl('en'))->toBeTrue();
    });

    it('honors an explicit RTL-to-LTR override in getDirection and isRtl', function (): void {
        config([
            'lingua.locales' => ['ar'],
            'lingua.default' => 'ar',
            'lingua.rtl_locales' => ['ar'],
            'lingua.locale_metadata' => [
                'ar' => ['direction' => 'ltr'],
            ],
        ]);

        expect($this->lingua->getDirection('ar'))->toBe('ltr')
            ->and($this->lingua->isRtl('ar'))->toBeFalse();
    });

    it('honors an explicit direction override using the current locale', function (): void {
        config([
            'lingua.locales' => ['en', 'ar'],
            'lingua.locale_metadata' => [
                'ar' => ['direction' => 'ltr'],
            ],
        ]);
        $this->lingua->setLocale('ar');

        // No argument resolves against the current locale.
        expect($this->lingua->getDirection())->toBe('ltr')
            ->and($this->lingua->isRtl())->toBeFalse();
    });

    it('honors an explicit RTL-to-LTR direction override and stays consistent', function (): void {
        // Arabic is configured as RTL; an explicit ltr metadata direction is
        // honored for metadata, direction, and isRtl alike.
        config([
            'lingua.locales' => ['ar'],
            'lingua.default' => 'ar',
            'lingua.rtl_locales' => ['ar'],
            'lingua.locale_metadata' => [
                'ar' => ['direction' => 'ltr'],
            ],
        ]);
        $this->lingua->setLocale('ar');

        $payload = $this->lingua->payload();
        $metadata = $this->lingua->localeMetadata();

        expect($metadata['ar']['direction'])->toBe('ltr')
            ->and($payload['localeMetadata']['ar']['direction'])->toBe('ltr')
            ->and($payload['direction'])->toBe('ltr')
            ->and($payload['isRtl'])->toBeFalse();
    });

    it('falls back to rtl_locales when metadata direction is omitted', function (): void {
        config([
            'lingua.locales' => ['en', 'ar'],
            'lingua.rtl_locales' => ['ar'],
            'lingua.locale_metadata' => [
                'en' => [],
                'ar' => [],
            ],
        ]);

        $metadata = $this->lingua->localeMetadata();

        expect($metadata['en']['direction'])->toBe('ltr')
            ->and($metadata['ar']['direction'])->toBe('rtl');
    });

    it('falls back to rtl_locales when metadata direction is invalid', function (): void {
        config([
            'lingua.locales' => ['en'],
            'lingua.rtl_locales' => [],
            'lingua.locale_metadata' => [
                'en' => ['direction' => 'invalid'],
            ],
        ]);

        $metadata = $this->lingua->localeMetadata();

        expect($metadata['en']['direction'])->toBe('ltr');
    });

    it('keeps an explicitly configured direction consistent when it matches rtl_locales', function (): void {
        config([
            'lingua.locales' => ['ar'],
            'lingua.rtl_locales' => ['ar'],
            'lingua.locale_metadata' => [
                'ar' => ['direction' => 'rtl'],
            ],
        ]);

        expect($this->lingua->localeMetadata()['ar']['direction'])->toBe('rtl')
            ->and($this->lingua->getDirection('ar'))->toBe('rtl')
            ->and($this->lingua->isRtl('ar'))->toBeTrue();
    });

    it('is included in the payload for every supported locale', function (): void {
        config(['lingua.locales' => ['en', 'ar']]);
        $this->lingua->setLocale('ar');

        $payload = $this->lingua->payload();

        expect($payload)->toHaveKey('localeMetadata')
            ->and($payload['localeMetadata'])->toHaveKeys(['en', 'ar'])
            ->and($payload['localeMetadata']['ar']['direction'])->toBe('rtl')
            ->and($payload['direction'])->toBe('rtl')
            ->and($payload['isRtl'])->toBeTrue();
    });

    it('keeps payload direction consistent when metadata overrides rtl_locales', function (): void {
        // An explicit metadata direction is honored for metadata, direction,
        // and isRtl alike, so all three stay consistent.
        config([
            'lingua.locales' => ['en', 'ar'],
            'lingua.rtl_locales' => ['ar'],
            'lingua.locale_metadata' => [
                'en' => ['direction' => 'rtl'],
                'ar' => ['direction' => 'ltr'],
            ],
        ]);
        $this->lingua->setLocale('en');

        $payload = $this->lingua->payload();

        expect($payload['localeMetadata']['en']['direction'])->toBe('rtl')
            ->and($payload['direction'])->toBe('rtl')
            ->and($payload['isRtl'])->toBeTrue();

        $this->lingua->setLocale('ar');
        $payload = $this->lingua->payload();

        expect($payload['localeMetadata']['ar']['direction'])->toBe('ltr')
            ->and($payload['direction'])->toBe('ltr')
            ->and($payload['isRtl'])->toBeFalse();
    });

    it('normalizes hyphenated metadata keys when resolving direction', function (): void {
        // A hyphenated metadata key (en-US) must resolve the same as its
        // canonical form (en_US) across metadata, direction, and isRtl.
        config([
            'lingua.locales' => ['en_US'],
            'lingua.default' => 'en_US',
            'lingua.locale_metadata' => [
                'en-US' => ['direction' => 'rtl'],
            ],
        ]);
        $this->lingua->setLocale('en_US');

        $metadata = $this->lingua->localeMetadata();

        expect($metadata['en_US']['direction'])->toBe('rtl')
            ->and($this->lingua->getDirection('en_US'))->toBe('rtl')
            ->and($this->lingua->isRtl('en_US'))->toBeTrue();

        $payload = $this->lingua->payload();
        expect($payload['localeMetadata']['en_US']['direction'])->toBe('rtl')
            ->and($payload['direction'])->toBe('rtl')
            ->and($payload['isRtl'])->toBeTrue();
    });
});

describe('getDirection', function (): void {
    it('returns rtl for Arabic locale', function (): void {
        config(['lingua.locales' => ['en', 'ar']]);
        $this->lingua->setLocale('ar');

        expect($this->lingua->getDirection())->toBe('rtl');
    });

    it('returns ltr for English locale', function (): void {
        config(['lingua.locales' => ['en', 'ar']]);
        $this->lingua->setLocale('en');

        expect($this->lingua->getDirection())->toBe('ltr');
    });

    it('returns rtl for specified RTL locale parameter', function (): void {
        expect($this->lingua->getDirection('ar'))->toBe('rtl');
        expect($this->lingua->getDirection('he'))->toBe('rtl');
        expect($this->lingua->getDirection('fa'))->toBe('rtl');
    });

    it('returns ltr for specified LTR locale parameter', function (): void {
        expect($this->lingua->getDirection('en'))->toBe('ltr');
        expect($this->lingua->getDirection('fr'))->toBe('ltr');
        expect($this->lingua->getDirection('de'))->toBe('ltr');
    });

    it('returns rtl for locale with region code when base is RTL', function (): void {
        expect($this->lingua->getDirection('ar_SA'))->toBe('rtl');
        expect($this->lingua->getDirection('he_IL'))->toBe('rtl');
    });

    it('returns ltr for locale with region code when base is LTR', function (): void {
        expect($this->lingua->getDirection('en_US'))->toBe('ltr');
        expect($this->lingua->getDirection('pt_BR'))->toBe('ltr');
    });
});

describe('Lingua Coverage Edge Cases', function (): void {
    it('returns empty array when php translation file returns non-array', function (): void {
        $langPath = lang_path('en');
        if (! File::exists($langPath)) {
            File::makeDirectory($langPath, 0755, true);
        }

        File::put($langPath.'/bad.php', '<?php return "not an array";');

        $lingua = new Lingua($this->app);

        $translations = $lingua->translationGroup('bad');

        expect($translations)->toBe([]);

        File::delete($langPath.'/bad.php');
    });

    it('skips non-array fallback groups in merge', function (): void {
        $driver = new PhpTranslationDriver($this->app);

        $method = new ReflectionMethod(PhpTranslationDriver::class, 'mergeFallbackGroups');

        $fallback = [
            'common' => ['app' => 'Base'],
            'invalid' => 'bad',
        ];
        $current = [
            'common' => ['app' => 'Current'],
        ];

        /** @var array<string, mixed> $merged */
        $merged = $method->invoke($driver, $fallback, $current);

        expect($merged)->toBe([
            'common' => ['app' => 'Current'],
        ]);
    });

    it('uses injected resolvers instead of the default ones', function (): void {
        $resolver = new class implements LocaleResolverInterface
        {
            public function resolve(Request $request): ?string
            {
                return null;
            }

            public function resolveAll(Request $request): array
            {
                return [];
            }
        };

        $lingua = new Lingua(app(), [$resolver]);

        expect($lingua->getLocale())->toBe('en');
    });
});
