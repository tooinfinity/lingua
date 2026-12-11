<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

beforeEach(function (): void {
    $this->collectMissingTranslations();
});

it('reports an unresolved key with its locale and translation group', function (): void {
    $result = __('messages.missing');

    expect($result)->toBe('messages.missing')
        ->and($this->missingTranslationReports())->toBe([
            ['key' => 'messages.missing', 'locale' => 'en', 'group' => 'messages'],
        ]);
});

it('does not report a key the current locale resolves', function (): void {
    $this->writeTranslationGroup('en', 'messages', ['welcome' => 'Welcome']);

    expect(__('messages.welcome'))->toBe('Welcome')
        ->and($this->missingTranslationReports())->toBe([]);
});

it('does not report a key the fallback locale resolves', function (): void {
    $this->writeTranslationGroup('en', 'messages', ['welcome' => 'Welcome']);
    $this->writeTranslationGroup('fr', 'messages', ['farewell' => 'Au revoir']);

    app()->setLocale('fr');

    expect(__('messages.welcome'))->toBe('Welcome')
        ->and($this->missingTranslationReports())->toBe([]);
});

it('reports each unresolved key once per request lifecycle', function (): void {
    __('messages.missing');
    __('messages.missing');
    __('messages.missing');

    expect($this->missingTranslationReports())->toHaveCount(1);
});

it('reports the same key again after the locale changes', function (): void {
    __('messages.missing');

    app()->setLocale('fr');
    __('messages.missing');

    expect($this->missingTranslationReports())->toBe([
        ['key' => 'messages.missing', 'locale' => 'en', 'group' => 'messages'],
        ['key' => 'messages.missing', 'locale' => 'fr', 'group' => 'messages'],
    ]);
});

it('does not report keys checked for existence', function (): void {
    expect(Lang::has('messages.missing'))->toBeFalse()
        ->and($this->missingTranslationReports())->toBe([]);
});

it('reports flat JSON keys without a translation group', function (): void {
    __('Missing line');

    expect($this->missingTranslationReports())->toBe([
        ['key' => 'Missing line', 'locale' => 'en', 'group' => null],
    ]);
});

it('reports namespaced keys with their package group', function (): void {
    __('vendor::messages.missing');

    expect($this->missingTranslationReports())->toBe([
        ['key' => 'vendor::messages.missing', 'locale' => 'en', 'group' => 'vendor::messages'],
    ]);
});

it('omits interpolation values from reports and log entries', function (): void {
    $logPath = $this->useDiagnosticsLogFile('lingua-diagnostics');

    __('messages.greeting', ['name' => 'Secret Name']);

    $logContents = File::get($logPath);

    expect(json_encode($this->missingTranslationReports(), JSON_THROW_ON_ERROR))
        ->not->toContain('Secret Name')
        ->and($logContents)->toContain('messages.greeting')
        ->and($logContents)->toContain('en')
        ->and($logContents)->not->toContain('Secret Name');
});

it('logs unresolved keys to the configured channel', function (): void {
    $logPath = $this->useDiagnosticsLogFile('lingua-diagnostics');

    __('messages.missing');

    expect(File::get($logPath))
        ->toContain('Lingua: unresolved translation key.')
        ->toContain('messages.missing')
        ->toContain('messages');
});

it('logs unresolved keys to the default channel when logging is enabled', function (): void {
    $logPath = $this->useDiagnosticsLogFile(true);

    __('auth.missing');

    expect(File::get($logPath))
        ->toContain('Lingua: unresolved translation key.')
        ->toContain('auth.missing');
});
