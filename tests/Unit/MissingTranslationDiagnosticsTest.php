<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use TooInfinity\Lingua\Lingua;
use TooInfinity\Lingua\Support\Diagnostics\MissingTranslationDiagnostics;

it('disables diagnostics by default', function (): void {
    expect(config('lingua.diagnostics.enabled'))->toBeFalse();
});

it('does not report unresolved keys when diagnostics are disabled', function (): void {
    $reports = [];

    app(Lingua::class)->onMissingTranslation(function (string $key) use (&$reports): void {
        $reports[] = $key;
    });

    __('messages.missing');

    expect($reports)->toBe([]);
});

it('preserves the requested key when a translation is missing', function (): void {
    expect(__('messages.missing'))->toBe('messages.missing');
});

it('does not log when diagnostics are disabled', function (): void {
    $logPath = lang_path('diagnostics.log');

    config([
        'logging.channels.lingua-diagnostics' => [
            'driver' => 'single',
            'path' => $logPath,
            'level' => 'warning',
        ],
        'lingua.diagnostics.log' => 'lingua-diagnostics',
    ]);

    __('messages.missing');

    expect(File::exists($logPath))->toBeFalse();
});

it('ignores reports when diagnostics are disabled even with a callback', function (): void {
    $reports = [];

    $diagnostics = app(MissingTranslationDiagnostics::class);
    $diagnostics->onMissingTranslation(function (string $key) use (&$reports): void {
        $reports[] = $key;
    });

    $diagnostics->report('messages.missing', 'en');

    expect($reports)->toBe([]);
});

it('derives the translation group from a dotted key', function (string $key, ?string $expected): void {
    expect(MissingTranslationDiagnostics::groupFor($key))->toBe($expected);
})->with([
    'group item' => ['messages.welcome', 'messages'],
    'nested item' => ['messages.auth.login', 'messages'],
    'flat line' => ['Welcome!', null],
    'empty group' => ['.welcome', null],
]);
