<?php

declare(strict_types=1);

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use TooInfinity\Lingua\Http\Middleware\LinguaMiddleware;
use TooInfinity\Lingua\Lingua;

beforeEach(function (): void {
    // Set up a simple route that returns JSON instead of Inertia view
    Route::middleware(['web', LinguaMiddleware::class])->get('/test-lingua', function () {
        // Resolve the shared closure to get actual data
        $shared = Inertia::getShared();
        $linguaData = isset($shared['lingua']) && is_callable($shared['lingua'])
            ? $shared['lingua']()
            : ($shared['lingua'] ?? null);

        return response()->json([
            'locale' => app()->getLocale(),
            'lingua' => $linguaData,
        ]);
    });
});

it('sets locale from session', function (): void {
    session()->put('lingua.locale', 'fr');

    $response = $this->get('/test-lingua');

    $response->assertOk();
    $response->assertJson(['locale' => 'fr']);
});

it('uses default locale when no session value exists', function (): void {
    $response = $this->get('/test-lingua');

    $response->assertOk();
    $response->assertJson(['locale' => 'en']);
});

it('uses the startup app locale for fallback after middleware changes the active locale', function (): void {
    config([
        'lingua.default' => null,
        'lingua.locales' => ['en', 'fr', 'es'],
        'app.locale' => 'en',
    ]);

    File::ensureDirectoryExists(lang_path('en'));
    File::put(lang_path('en').'/auth.php', '<?php return ["login" => "Login", "logout" => "Logout"];');
    File::put(lang_path('en').'/admin.php', '<?php return ["title" => "Admin"];');
    File::ensureDirectoryExists(lang_path('fr'));
    File::put(lang_path('fr').'/auth.php', '<?php return ["login" => "Connexion"];');
    session()->put('lingua.locale', 'fr');

    try {
        $response = $this->get('/test-lingua');

        $response->assertOk()
            ->assertJsonPath('locale', 'fr')
            ->assertJsonPath('lingua.translations.auth.login', 'Connexion')
            ->assertJsonPath('lingua.translations.auth.logout', 'Logout');

        expect(app()->getLocale())->toBe('fr')
            ->and(app(Lingua::class)->availableGroups())->toContain('admin');
    } finally {
        File::deleteDirectory(lang_path());
    }
});

it('shares translations via inertia', function (): void {
    $response = $this->get('/test-lingua');

    $response->assertOk();

    $linguaData = $response->json('lingua');

    expect($linguaData)->toBeArray()
        ->toHaveKey('locale')
        ->toHaveKey('locales')
        ->toHaveKey('translations')
        ->toHaveKey('direction')
        ->toHaveKey('isRtl')
        ->toHaveKey('localeSwitchEndpoint')
        ->toHaveKey('localeMetadata');

    expect($linguaData['locale'])->toBe('en');
    expect($linguaData['locales'])->toBe(['en', 'fr', 'es']);
    expect($linguaData['localeSwitchEndpoint'])->toBe('/locale');
    expect($linguaData)->toBe(app(Lingua::class)->payload());
});

it('publishes the registered locale-switch route including its prefix', function (): void {
    $route = Route::getRoutes()->getByName('lingua.locale.update');
    $originalUri = $route->uri();

    try {
        $route->setUri('admin/locale');

        expect(app(Lingua::class)->payload()['localeSwitchEndpoint'])->toBe('/admin/locale');
    } finally {
        $route->setUri($originalUri);
    }
});

it('matches the canonical Inertia payload contract fixture', function (): void {
    $fixture = json_decode(
        File::get(__DIR__.'/../Fixtures/lingua-contract.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    config()->set('lingua.locales', $fixture['locales']);
    config()->set('lingua.translation_driver', 'json');
    config()->set('lingua.rtl_locales', ['ar']);
    config()->set('lingua.locale_metadata', [
        'en' => [
            'display_name' => 'English',
            'native_name' => 'English',
            'direction' => 'ltr',
        ],
        'fr' => [
            'display_name' => 'French',
            'native_name' => 'français',
            'direction' => 'ltr',
        ],
        'ar' => [
            'display_name' => 'Arabic',
            'native_name' => 'العربية',
            'direction' => 'rtl',
        ],
    ]);

    File::ensureDirectoryExists(lang_path());
    File::put(
        lang_path('ar.json'),
        json_encode($fixture['translations'], JSON_THROW_ON_ERROR),
    );
    session()->put('lingua.locale', $fixture['locale']);

    try {
        $response = $this->get('/test-lingua');

        $response->assertOk();

        expect($response->json('lingua'))->toBe($fixture);
    } finally {
        File::deleteDirectory(lang_path());
    }
});

it('shares all php groups by default', function (): void {
    File::ensureDirectoryExists(lang_path('en'));
    File::put(lang_path('en/common.php'), '<?php return ["welcome" => "Welcome"];');
    File::put(lang_path('en/internal.php'), '<?php return ["code" => "Internal only"];');

    try {
        $response = $this->get('/test-lingua');

        $response->assertOk()
            ->assertJsonPath('lingua.translations.common.welcome', 'Welcome')
            ->assertJsonPath('lingua.translations.internal.code', 'Internal only');
    } finally {
        File::deleteDirectory(lang_path());
    }
});

it('excludes configured php groups from eager middleware sharing after fallback merge', function (): void {
    config([
        'lingua.locales' => ['en', 'fr'],
        'lingua.default' => 'en',
        'lingua.excluded_groups' => ['internal'],
    ]);
    File::ensureDirectoryExists(lang_path('en'));
    File::put(lang_path('en/common.php'), '<?php return ["welcome" => "Welcome", "fallback" => "Fallback value"];');
    File::put(lang_path('en/internal.php'), '<?php return ["code" => "Internal only"];');
    File::ensureDirectoryExists(lang_path('fr'));
    File::put(lang_path('fr/common.php'), '<?php return ["welcome" => "Bienvenue"];');
    session()->put('lingua.locale', 'fr');

    try {
        $response = $this->get('/test-lingua');

        $response->assertOk()
            ->assertJsonPath('lingua.translations.common.welcome', 'Bienvenue')
            ->assertJsonPath('lingua.translations.common.fallback', 'Fallback value')
            ->assertJsonMissingPath('lingua.translations.internal');
    } finally {
        File::deleteDirectory(lang_path());
    }
});

it('excludes configured php groups requested by lazy middleware', function (): void {
    config(['lingua.excluded_groups' => ['internal']]);
    File::ensureDirectoryExists(lang_path('en'));
    File::put(lang_path('en/common.php'), '<?php return ["welcome" => "Welcome"];');
    File::put(lang_path('en/internal.php'), '<?php return ["code" => "Internal only"];');

    Route::middleware(['web', 'lingua:internal,common'])->get('/test-lingua-lazy-excluded', function () {
        $shared = Inertia::getShared();
        $linguaData = isset($shared['lingua']) && is_callable($shared['lingua'])
            ? $shared['lingua']()
            : ($shared['lingua'] ?? null);

        return response()->json(['lingua' => $linguaData]);
    });

    try {
        $response = $this->get('/test-lingua-lazy-excluded');

        $response->assertOk()
            ->assertJsonPath('lingua.translations.common.welcome', 'Welcome')
            ->assertJsonMissingPath('lingua.translations.internal');
    } finally {
        File::deleteDirectory(lang_path());
    }
});

it('does not apply excluded groups to json translations', function (): void {
    config([
        'lingua.translation_driver' => 'json',
        'lingua.excluded_groups' => ['internal'],
    ]);
    File::ensureDirectoryExists(lang_path());
    File::put(lang_path('en.json'), json_encode([
        'internal' => 'JSON value',
        'Welcome' => 'Welcome!',
    ]));

    try {
        $response = $this->get('/test-lingua');

        $response->assertOk()
            ->assertJsonPath('lingua.translations.internal', 'JSON value')
            ->assertJsonPath('lingua.translations.Welcome', 'Welcome!');
    } finally {
        File::deleteDirectory(lang_path());
    }
});

it('shares ltr direction for english locale', function (): void {
    session()->put('lingua.locale', 'en');

    $response = $this->get('/test-lingua');

    $response->assertOk();

    $linguaData = $response->json('lingua');

    expect($linguaData['direction'])->toBe('ltr');
    expect($linguaData['isRtl'])->toBeFalse();
});

it('shares rtl direction for arabic locale', function (): void {
    // Add Arabic to supported locales for this test
    config()->set('lingua.locales', ['en', 'fr', 'es', 'ar']);

    session()->put('lingua.locale', 'ar');

    $response = $this->get('/test-lingua');

    $response->assertOk();

    $linguaData = $response->json('lingua');

    expect($linguaData['direction'])->toBe('rtl');
    expect($linguaData['isRtl'])->toBeTrue();
});

describe('middleware auto-registration', function (): void {
    it('registers middleware alias for manual usage', function (): void {
        /** @var Router $router */
        $router = app(Router::class);
        $middlewareAliases = $router->getMiddleware();

        expect($middlewareAliases)->toHaveKey('lingua')
            ->and($middlewareAliases['lingua'])->toBe(LinguaMiddleware::class);
    });

    it('auto-registers middleware to web group by default', function (): void {
        /** @var Router $router */
        $router = app(Router::class);
        $middlewareGroups = $router->getMiddlewareGroups();

        expect($middlewareGroups)->toHaveKey('web')
            ->and($middlewareGroups['web'])->toContain(LinguaMiddleware::class);
    });

    it('verifies middleware auto_register config defaults to true', function (): void {
        expect(config('lingua.middleware.auto_register'))->toBeTrue();
    });

    it('verifies middleware group config defaults to web', function (): void {
        expect(config('lingua.middleware.group'))->toBe('web');
    });

    it('middleware works when applied via alias', function (): void {
        Route::middleware(['web', 'lingua'])->get('/test-lingua-alias', function () {
            $shared = Inertia::getShared();
            $linguaData = isset($shared['lingua']) && is_callable($shared['lingua'])
                ? $shared['lingua']()
                : ($shared['lingua'] ?? null);

            return response()->json([
                'locale' => app()->getLocale(),
                'lingua' => $linguaData,
            ]);
        });

        session()->put('lingua.locale', 'es');

        $response = $this->get('/test-lingua-alias');

        $response->assertOk();
        $response->assertJson(['locale' => 'es']);
    });
});
