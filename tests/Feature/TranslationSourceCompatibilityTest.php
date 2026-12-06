<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use TooInfinity\Lingua\Lingua;

it('does not include framework translations in PHP or JSON payloads', function (): void {
    expect(File::exists(lang_path('en/validation.php')))->toBeFalse()
        ->and(File::exists(lang_path('en.json')))->toBeFalse()
        ->and(__('validation.accepted'))->toBe('The :attribute field must be accepted.');

    foreach (['php', 'json'] as $driver) {
        config(['lingua.translation_driver' => $driver]);

        expect(app(Lingua::class)->translations())->toBe([]);
    }
});
