<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Tests\Feature;

use TooInfinity\Lingua\Tests\Fixtures\DiagnosticsWithExistingCallbackTestCase;

final class MissingKeyCallbackPreservationTest extends DiagnosticsWithExistingCallbackTestCase
{
    public function test_enabled_diagnostics_keep_an_existing_translator_callback_working(): void
    {
        expect(__('messages.missing'))->toBe('app:messages.missing');
    }

    public function test_enabled_diagnostics_still_report_keys_handled_by_the_existing_callback(): void
    {
        $reports = [];
        app(\TooInfinity\Lingua\Lingua::class)->onMissingTranslation(
            function (string $key, string $locale, ?string $group) use (&$reports): void {
                $reports[] = ['key' => $key, 'locale' => $locale, 'group' => $group];
            },
        );

        __('messages.missing');

        expect($reports)->toBe([
            ['key' => 'messages.missing', 'locale' => 'en', 'group' => 'messages'],
        ]);
    }
}
