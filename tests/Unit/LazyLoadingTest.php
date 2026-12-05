<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use TooInfinity\Lingua\Exceptions\InvalidTranslationGroupException;
use TooInfinity\Lingua\Lingua;

beforeEach(function (): void {
    $this->lingua = app(Lingua::class);

    // Set up test translation files
    $this->langPath = lang_path('en');
    File::ensureDirectoryExists($this->langPath);

    File::put($this->langPath.'/common.php', '<?php return ["app_name" => "Test App", "welcome" => "Welcome"];');
    File::put($this->langPath.'/auth.php', '<?php return ["login" => "Login", "logout" => "Logout"];');
    File::put($this->langPath.'/validation.php', '<?php return ["required" => "Required field", "email" => "Invalid email"];');
    File::put($this->langPath.'/dashboard.php', '<?php return ["title" => "Dashboard", "stats" => "Statistics"];');
});

afterEach(function (): void {
    // Cleanup
    File::deleteDirectory(lang_path());

});

describe('availableGroups', function (): void {
    it('returns all available translation groups for current locale', function (): void {
        $groups = $this->lingua->availableGroups();

        expect($groups)->toBeArray()
            ->toContain('common')
            ->toContain('auth')
            ->toContain('validation')
            ->toContain('dashboard');
    });

    it('returns sorted groups', function (): void {
        $groups = $this->lingua->availableGroups();

        expect($groups)->toBe(['auth', 'common', 'dashboard', 'validation']);
    });

    it('returns empty array when locale directory does not exist', function (): void {
        File::deleteDirectory(lang_path());

        $groups = $this->lingua->availableGroups();

        expect($groups)->toBe([]);
    });

    it('includes groups from the default locale when the active locale differs', function (): void {
        config([
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        // No French directory exists; the groups only live in the default locale.
        $this->lingua->setLocale('fr');

        $groups = $this->lingua->availableGroups();

        expect($groups)->toBe(['auth', 'common', 'dashboard', 'validation']);
    });

    it('keeps the startup app locale as default after switching locale', function (): void {
        config([
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => null,
            'app.locale' => 'en',
        ]);

        File::ensureDirectoryExists(lang_path('fr'));
        File::put(lang_path('fr').'/auth.php', '<?php return ["login" => "Connexion"];');
        File::put(lang_path('fr').'/messages.php', '<?php return ["hello" => "Bonjour"];');

        $this->lingua->setLocale('fr');

        expect($this->lingua->translationGroup('auth'))
            ->toBe(['login' => 'Connexion', 'logout' => 'Logout'])
            ->and($this->lingua->availableGroups())
            ->toContain('auth', 'messages', 'validation');
    });

    it('returns the union of current and default locale groups, deduplicated and sorted', function (): void {
        config([
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        File::ensureDirectoryExists(lang_path('fr'));
        File::put(lang_path('fr').'/messages.php', '<?php return ["hello" => "Bonjour"];');

        $this->lingua->setLocale('fr');

        $groups = $this->lingua->availableGroups();

        expect($groups)->toBe(['auth', 'common', 'dashboard', 'messages', 'validation']);
    });

    it('returns empty array when neither current nor default locale has a directory', function (): void {
        config([
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        $this->lingua->setLocale('fr');
        File::deleteDirectory(lang_path());

        $groups = $this->lingua->availableGroups();

        expect($groups)->toBe([]);
    });

    it('returns current locale groups only when the default locale matches the current locale', function (): void {
        config([
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'fr',
        ]);

        File::ensureDirectoryExists(lang_path('fr'));
        File::put(lang_path('fr').'/messages.php', '<?php return ["hello" => "Bonjour"];');

        $this->lingua->setLocale('fr');

        $groups = $this->lingua->availableGroups();

        expect($groups)->toContain('messages')
            ->not->toContain('common');
    });
});

describe('translationGroup', function (): void {
    it('loads a single translation group', function (): void {
        $translations = $this->lingua->translationGroup('auth');

        expect($translations)->toBe([
            'login' => 'Login',
            'logout' => 'Logout',
        ]);
    });

    it('falls back to default locale keys when missing', function (): void {
        config([
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        File::ensureDirectoryExists(lang_path('fr'));
        File::put(lang_path('fr').'/auth.php', '<?php return ["login" => "Connexion"];');

        $this->lingua->setLocale('fr');

        $translations = $this->lingua->translationGroup('auth');

        expect($translations['login'])->toBe('Connexion')
            ->and($translations['logout'])->toBe('Logout');
    });

    it('returns current translations when default locale matches current', function (): void {
        config([
            'lingua.locales' => ['en'],
            'lingua.default' => 'en',
        ]);

        $translations = $this->lingua->translationGroup('auth');

        expect($translations)->toBe([
            'login' => 'Login',
            'logout' => 'Logout',
        ]);
    });

    it('returns current translations when fallback group is missing', function (): void {
        config([
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        File::ensureDirectoryExists(lang_path('fr'));
        File::put(lang_path('fr').'/auth.php', '<?php return ["login" => "Connexion"];');
        File::delete(lang_path('en').'/auth.php');

        $this->lingua->setLocale('fr');

        $translations = $this->lingua->translationGroup('auth');

        expect($translations)->toBe([
            'login' => 'Connexion',
        ]);
    });

    it('returns empty array for non-existent group', function (): void {
        $translations = $this->lingua->translationGroup('nonexistent');

        expect($translations)->toBe([]);
    });

    it('loads different groups independently', function (): void {
        $auth = $this->lingua->translationGroup('auth');
        $validation = $this->lingua->translationGroup('validation');

        expect($auth)->toHaveKey('login')
            ->not->toHaveKey('required');

        expect($validation)->toHaveKey('required')
            ->not->toHaveKey('login');
    });

    it('loads groups with dots in the name', function (): void {
        File::put($this->langPath.'/vendor.package.php', '<?php return ["key" => "value"];');

        $translations = $this->lingua->translationGroup('vendor.package');

        expect($translations)->toBe(['key' => 'value']);
    });

    it('throws for group names with path traversal', function (): void {
        $this->lingua->translationGroup('../secret');
    })->throws(InvalidTranslationGroupException::class);

    it('throws for group names with path separators', function (): void {
        $this->lingua->translationGroup('auth/../secret');
    })->throws(InvalidTranslationGroupException::class);

    it('throws for group names with backslash separators', function (): void {
        $this->lingua->translationGroup('auth\\..\\secret');
    })->throws(InvalidTranslationGroupException::class);

    it('throws for group names containing null bytes', function (): void {
        $this->lingua->translationGroup("auth\0../secret");
    })->throws(InvalidTranslationGroupException::class);

    it('throws for dot group name', function (): void {
        $this->lingua->translationGroup('.');
    })->throws(InvalidTranslationGroupException::class);

    it('throws for double-dot group name', function (): void {
        $this->lingua->translationGroup('..');
    })->throws(InvalidTranslationGroupException::class);

    it('throws for empty group name', function (): void {
        $this->lingua->translationGroup('');
    })->throws(InvalidTranslationGroupException::class);

    it('throws for group names with invalid characters', function (): void {
        $this->lingua->translationGroup('auth;rm -rf');
    })->throws(InvalidTranslationGroupException::class);

    it('translationsFor throws for an invalid group', function (): void {
        $this->lingua->translationsFor(['auth', '../secret']);
    })->throws(InvalidTranslationGroupException::class);

    it('does not load a group whose resolved path is outside the locale directory', function (): void {
        $outsideFile = sys_get_temp_dir().'/lingua-path-traversal-test.php';
        File::put($outsideFile, '<?php return ["leaked" => true];');

        $symlink = $this->langPath.'/safe-link.php';
        symlink($outsideFile, $symlink);

        $translations = $this->lingua->translationGroup('safe-link');

        expect($translations)->toBe([]);

        File::delete($outsideFile);
        File::delete($symlink);
    });
});

describe('translationsFor', function (): void {
    it('loads multiple translation groups', function (): void {
        $translations = $this->lingua->translationsFor(['auth', 'common']);

        expect($translations)->toHaveKey('auth')
            ->toHaveKey('common')
            ->not->toHaveKey('validation')
            ->not->toHaveKey('dashboard');

        expect($translations['auth'])->toBe([
            'login' => 'Login',
            'logout' => 'Logout',
        ]);

        expect($translations['common'])->toBe([
            'app_name' => 'Test App',
            'welcome' => 'Welcome',
        ]);
    });

    it('returns empty array for empty groups array', function (): void {
        $translations = $this->lingua->translationsFor([]);

        expect($translations)->toBe([]);
    });

    it('skips non-existent groups', function (): void {
        $translations = $this->lingua->translationsFor(['auth', 'nonexistent', 'common']);

        expect($translations)->toHaveKey('auth')
            ->toHaveKey('common')
            ->not->toHaveKey('nonexistent');
    });

    it('handles single group in array', function (): void {
        $translations = $this->lingua->translationsFor(['dashboard']);

        expect($translations)->toBe([
            'dashboard' => [
                'title' => 'Dashboard',
                'stats' => 'Statistics',
            ],
        ]);
    });
});

describe('translations for php driver', function (): void {
    it('loads all translations', function (): void {
        $translations = $this->lingua->translations();

        expect($translations)->toHaveKey('common')
            ->toHaveKey('auth')
            ->toHaveKey('validation')
            ->toHaveKey('dashboard');
    });

    it('merges fallback groups when loading all translations', function (): void {
        config([
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        File::ensureDirectoryExists(lang_path('fr'));
        File::put(lang_path('fr').'/common.php', '<?php return ["app_name" => "Nom App"];');
        File::delete(lang_path('fr').'/validation.php');

        $this->lingua->setLocale('fr');

        $translations = $this->lingua->translations();

        expect($translations['common']['app_name'])->toBe('Nom App')
            ->and($translations['common']['welcome'])->toBe('Welcome')
            ->and($translations)->toHaveKey('validation');
    });

    it('replaces list-valued PHP translations without mixing fallback entries in eager and lazy loading', function (): void {
        config([
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        File::ensureDirectoryExists(lang_path('fr'));
        File::put(lang_path('en').'/lists.php', <<<'PHP'
<?php return [
    'same_length' => ['one', 'two'],
    'different_length' => ['fallback-one', 'fallback-two'],
    'fallback_only' => ['first', 'second'],
    'empty_override' => ['fallback'],
    'nested' => [
        'labels' => ['first' => 'Default first', 'second' => 'Default second'],
        'steps' => ['default step one', 'default step two'],
    ],
];
PHP);
        File::put(lang_path('en').'/sequence.php', "<?php return ['first', 'second'];");
        File::put(lang_path('fr').'/sequence.php', "<?php return ['premier'];");
        File::put(lang_path('fr').'/lists.php', <<<'PHP'
<?php return [
    'same_length' => ['un', 'deux'],
    'different_length' => ['traduit'],
    'current_only' => ['locale-specific'],
    'empty_override' => [],
    'nested' => [
        'labels' => ['first' => 'Premier'],
        'steps' => ['étape'],
    ],
];
PHP);

        $this->lingua->setLocale('fr');

        $expected = [
            'same_length' => ['un', 'deux'],
            'different_length' => ['traduit'],
            'fallback_only' => ['first', 'second'],
            'empty_override' => [],
            'nested' => [
                'labels' => ['first' => 'Premier', 'second' => 'Default second'],
                'steps' => ['étape'],
            ],
            'current_only' => ['locale-specific'],
        ];

        expect($this->lingua->translations()['lists'])->toBe($expected)
            ->and($this->lingua->translationGroup('lists'))->toBe($expected)
            ->and($this->lingua->translations()['sequence'])->toBe(['premier'])
            ->and($this->lingua->translationGroup('sequence'))->toBe(['premier']);
    });

    it('returns current translations when fallback locale files are missing', function (): void {
        config([
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        File::ensureDirectoryExists(lang_path('fr'));
        File::put(lang_path('fr').'/common.php', '<?php return ["app_name" => "Nom App"];');
        File::deleteDirectory(lang_path('en'));

        $this->lingua->setLocale('fr');

        $translations = $this->lingua->translations();

        expect($translations)->toBe([
            'common' => [
                'app_name' => 'Nom App',
            ],
        ]);
    });
});

describe('translations with json driver', function (): void {
    it('always loads all translations with json driver regardless of lazy loading', function (): void {
        config([
            'lingua.translation_driver' => 'json',
        ]);

        // Create JSON translations
        File::put(lang_path('en.json'), json_encode([
            'Welcome' => 'Welcome!',
            'Hello' => 'Hello, World!',
            'Goodbye' => 'Goodbye!',
        ]));

        $translations = $this->lingua->translations();

        expect($translations)->toBe([
            'Welcome' => 'Welcome!',
            'Hello' => 'Hello, World!',
            'Goodbye' => 'Goodbye!',
        ]);
    });

    it('falls back to default locale keys when missing', function (): void {
        config([
            'lingua.translation_driver' => 'json',
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        File::put(lang_path('en.json'), json_encode([
            'Welcome' => 'Welcome!',
            'Goodbye' => 'Goodbye!',
        ]));
        File::put(lang_path('fr.json'), json_encode([
            'Welcome' => 'Bienvenue!',
        ]));

        $this->lingua->setLocale('fr');

        $translations = $this->lingua->translations();

        expect($translations['Welcome'])->toBe('Bienvenue!')
            ->and($translations['Goodbye'])->toBe('Goodbye!');
    });

    it('returns current translations when default locale matches current', function (): void {
        config([
            'lingua.translation_driver' => 'json',
            'lingua.locales' => ['en'],
            'lingua.default' => 'en',
        ]);

        File::put(lang_path('en.json'), json_encode([
            'Welcome' => 'Welcome!',
        ]));

        $translations = $this->lingua->translations();

        expect($translations)->toBe([
            'Welcome' => 'Welcome!',
        ]);
    });

    it('returns current translations when fallback json is missing', function (): void {
        config([
            'lingua.translation_driver' => 'json',
            'lingua.locales' => ['en', 'fr'],
            'lingua.default' => 'en',
        ]);

        File::put(lang_path('fr.json'), json_encode([
            'Welcome' => 'Bienvenue!',
        ]));

        $this->lingua->setLocale('fr');

        $translations = $this->lingua->translations();

        expect($translations)->toBe([
            'Welcome' => 'Bienvenue!',
        ]);
    });

    describe('translationGroup with json driver', function (): void {
        it('returns empty array since json format has no groups', function (): void {
            config(['lingua.translation_driver' => 'json']);

            File::put(lang_path('en.json'), json_encode([
                'Welcome' => 'Welcome!',
                'auth.login' => 'Login',
            ]));

            // A PHP group file also exists; it must not be read implicitly.
            File::put(lang_path('en').'/auth.php', '<?php return ["login" => "PHP Login"];');

            $translations = $this->lingua->translationGroup('auth');

            expect($translations)->toBe([]);
        });

        it('does not apply php fallback when a json group is requested', function (): void {
            config([
                'lingua.translation_driver' => 'json',
                'lingua.locales' => ['en', 'fr'],
                'lingua.default' => 'en',
            ]);

            File::put(lang_path('en.json'), json_encode([
                'Welcome' => 'Welcome!',
            ]));
            File::put(lang_path('fr.json'), json_encode([
                'Welcome' => 'Bienvenue!',
            ]));
            // PHP fallback group file for the default locale must be ignored.
            File::put(lang_path('en').'/auth.php', '<?php return ["login" => "PHP Login"];');

            $this->lingua->setLocale('fr');

            $translations = $this->lingua->translationGroup('auth');

            expect($translations)->toBe([]);
        });

        it('keeps eager and lazy access consistent for json driver', function (): void {
            config(['lingua.translation_driver' => 'json']);

            File::put(lang_path('en.json'), json_encode([
                'Welcome' => 'Welcome!',
                'auth.login' => 'Login',
            ]));

            $eager = $this->lingua->translations();
            $lazy = $this->lingua->translationGroup('auth');

            expect($eager)->toBe([
                'Welcome' => 'Welcome!',
                'auth.login' => 'Login',
            ]);
            expect($lazy)->toBe([]);
        });
    });

    describe('translationsFor with json driver', function (): void {
        it('returns empty array since json format has no groups', function (): void {
            config(['lingua.translation_driver' => 'json']);

            File::put(lang_path('en.json'), json_encode([
                'Welcome' => 'Welcome!',
            ]));
            File::put(lang_path('en').'/auth.php', '<?php return ["login" => "PHP Login"];');

            $translations = $this->lingua->translationsFor(['auth']);

            expect($translations)->toBe([]);
        });
    });

    describe('translationGroup with php driver', function (): void {
        it('retains php group loading and fallback behavior', function (): void {
            config([
                'lingua.translation_driver' => 'php',
                'lingua.locales' => ['en', 'fr'],
                'lingua.default' => 'en',
            ]);

            File::ensureDirectoryExists(lang_path('fr'));
            File::put(lang_path('fr').'/auth.php', '<?php return ["login" => "Connexion"];');

            $this->lingua->setLocale('fr');

            $translations = $this->lingua->translationGroup('auth');

            expect($translations['login'])->toBe('Connexion')
                ->and($translations['logout'])->toBe('Logout');
        });
    });
});
