<?php

declare(strict_types=1);

use TooInfinity\Lingua\Lingua;

it('sets session locale when posting valid locale', function (): void {
    $this->post(route('lingua.locale.update'), ['locale' => 'fr'])
        ->assertRedirect();

    expect(session()->get('lingua.locale'))->toBe('fr');
});

it('accepts normalized regional locale spellings', function (): void {
    config(['lingua.locales' => ['en_US', 'fr_FR']]);

    foreach (['fr-FR', 'fr_FR', 'FR-fr'] as $locale) {
        $this->post(route('lingua.locale.update'), ['locale' => $locale])
            ->assertRedirect();

        expect(session()->get('lingua.locale'))->toBe('fr_FR');
    }
});

it('accepts script and multi-subtag locale spellings', function (): void {
    config(['lingua.locales' => ['zh_Hant', 'zh_Hant_TW']]);

    $this->post(route('lingua.locale.update'), ['locale' => 'ZH-hANT-tw'])
        ->assertRedirect();

    expect(session()->get('lingua.locale'))->toBe('zh_Hant_TW');
});

it('rejects invalid locale', function (): void {
    $this->post(route('lingua.locale.update'), ['locale' => 'invalid'])
        ->assertSessionHasErrors('locale');
});

it('rejects unsupported regional locale spellings', function (): void {
    config(['lingua.locales' => ['en_US', 'fr_FR']]);

    $this->post(route('lingua.locale.update'), ['locale' => 'de-DE'])
        ->assertSessionHasErrors('locale');
});

it('redirects back after setting locale', function (): void {
    $this->from('/previous-page')
        ->post(route('lingua.locale.update'), ['locale' => 'es'])
        ->assertRedirect('/previous-page');
});

it('updates app locale after setting', function (): void {
    $this->post(route('lingua.locale.update'), ['locale' => 'fr'])
        ->assertRedirect();

    /** @var Lingua $lingua */
    $lingua = app(Lingua::class);

    expect($lingua->getLocale())->toBe('fr');
});
