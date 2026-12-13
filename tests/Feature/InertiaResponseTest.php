<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use TooInfinity\Lingua\Http\Middleware\LinguaMiddleware;

beforeEach(function (): void {
    config([
        'lingua.default' => 'en',
        'lingua.locales' => ['en', 'ar'],
        'lingua.rtl_locales' => ['ar'],
    ]);

    File::ensureDirectoryExists(lang_path('en'));
    File::put(lang_path('en/auth.php'), '<?php return ["login" => "Login"];');
    File::ensureDirectoryExists(lang_path('ar'));
    File::put(lang_path('ar/auth.php'), '<?php return ["login" => "دخول"];');

    Route::middleware(['web', LinguaMiddleware::class])->get('/inertia-lingua', fn () => Inertia::render('Test/Lingua', ['message' => 'Page prop']));
    Route::middleware(['web', LinguaMiddleware::class])->get('/inertia-lingua-active-locale', function () {
        app()->setLocale('ar');

        return Inertia::render('Test/Lingua', ['activeLocale' => app()->getLocale()]);
    });
});

it('uses Laravel active locale for lazy Inertia payload after downstream locale changes', function (): void {
    $this->get('/inertia-lingua-active-locale', ['X-Inertia' => 'true'])
        ->assertOk()
        ->assertJsonPath('props.activeLocale', 'ar')
        ->assertJsonPath('props.lingua.locale', 'ar')
        ->assertJsonPath('props.lingua.translations.auth.login', 'دخول')
        ->assertJsonPath('props.lingua.direction', 'rtl')
        ->assertJsonPath('props.lingua.isRtl', true)
        ->assertJsonPath('props.lingua.localeMetadata.ar.displayName', 'ar')
        ->assertJsonPath('props.lingua.localeMetadata.ar.direction', 'rtl')
        ->assertJsonPath('props.lingua.localeMetadata.en.displayName', 'en')
        ->assertJsonPath('props.lingua.localeMetadata.en.direction', 'ltr');
});

it('serializes Lingua shared props in full and partial Inertia responses after locale switching', function (): void {
    $headers = ['X-Inertia' => 'true'];

    $response = $this->get('/inertia-lingua', $headers);

    $response->assertOk()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'Test/Lingua')
        ->assertJsonPath('props.message', 'Page prop')
        ->assertJsonStructure([
            'props' => [
                'lingua' => ['locale', 'locales', 'translations', 'direction', 'isRtl', 'localeMetadata'],
            ],
        ])
        ->assertJsonPath('props.lingua.locale', 'en')
        ->assertJsonPath('props.lingua.locales', ['en', 'ar'])
        ->assertJsonPath('props.lingua.translations.auth.login', 'Login')
        ->assertJsonPath('props.lingua.direction', 'ltr')
        ->assertJsonPath('props.lingua.isRtl', false);

    $this->from('/inertia-lingua')
        ->post('/locale', ['locale' => 'ar'])
        ->assertRedirect('/inertia-lingua');

    $switchedResponse = $this->get('/inertia-lingua', $headers);

    $switchedResponse->assertOk()
        ->assertJsonPath('props.lingua.locale', 'ar')
        ->assertJsonPath('props.lingua.translations.auth.login', 'دخول')
        ->assertJsonPath('props.lingua.direction', 'rtl')
        ->assertJsonPath('props.lingua.isRtl', true)
        ->assertJsonPath('props.lingua.localeMetadata.ar.displayName', 'ar')
        ->assertJsonPath('props.lingua.localeMetadata.ar.direction', 'rtl')
        ->assertJsonPath('props.lingua.localeMetadata.en.displayName', 'en')
        ->assertJsonPath('props.lingua.localeMetadata.en.direction', 'ltr');

    $partialResponse = $this->get('/inertia-lingua', [
        ...$headers,
        'X-Inertia-Partial-Component' => 'Test/Lingua',
        'X-Inertia-Partial-Data' => 'lingua',
    ]);

    $partialResponse->assertOk()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'Test/Lingua')
        ->assertJsonStructure([
            'props' => [
                'lingua' => ['locale', 'locales', 'translations', 'direction', 'isRtl', 'localeMetadata'],
            ],
        ])
        ->assertJsonPath('props.lingua.locale', 'ar')
        ->assertJsonPath('props.lingua.locales', ['en', 'ar'])
        ->assertJsonPath('props.lingua.translations.auth.login', 'دخول')
        ->assertJsonPath('props.lingua.direction', 'rtl')
        ->assertJsonPath('props.lingua.isRtl', true)
        ->assertJsonPath('props.lingua.localeMetadata.ar.displayName', 'ar')
        ->assertJsonPath('props.lingua.localeMetadata.ar.direction', 'rtl')
        ->assertJsonPath('props.lingua.localeMetadata.en.displayName', 'en')
        ->assertJsonPath('props.lingua.localeMetadata.en.direction', 'ltr');
});
