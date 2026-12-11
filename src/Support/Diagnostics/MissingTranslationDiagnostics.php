<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Support\Diagnostics;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Log;

/**
 * Collects translation keys that remain unresolved after Laravel's normal
 * lookup and fallback behavior.
 *
 * Diagnostics are disabled unless `lingua.diagnostics.enabled` is `true`.
 * Reports are deduplicated per locale and key for the lifetime of the container
 * scope, so one request never reports the same key twice. Interpolation values
 * are never part of a report.
 */
final class MissingTranslationDiagnostics
{
    /**
     * Reported keys, keyed by locale and translation key.
     *
     * @var array<string, true>
     */
    private array $reported = [];

    /**
     * Registered callbacks.
     *
     * @var list<callable(string, string, string|null): void>
     */
    private array $callbacks = [];

    public function __construct(private readonly ConfigRepository $config) {}

    /**
     * Derive the translation group from a dotted translation key.
     *
     * Returns null for keys that do not name a group item, for example a flat
     * JSON line used with Laravel's `__()` helper.
     */
    public static function groupFor(string $key): ?string
    {
        if (! str_contains($key, '.')) {
            return null;
        }

        $group = explode('.', $key, 2)[0];

        return $group === '' ? null : $group;
    }

    /**
     * Determine if missing translation diagnostics are enabled.
     */
    public function enabled(): bool
    {
        return $this->config->get('lingua.diagnostics.enabled', false) === true;
    }

    /**
     * Register a callback that receives every unresolved key once per locale.
     *
     * @param  callable(string $key, string $locale, string|null $group): void  $callback
     */
    public function onMissingTranslation(callable $callback): void
    {
        $this->callbacks[] = $callback;
    }

    /**
     * Report a translation key that no locale could resolve.
     */
    public function report(string $key, string $locale): void
    {
        if (! $this->enabled()) {
            return;
        }

        $signature = $locale."\0".$key;

        if (isset($this->reported[$signature])) {
            return;
        }

        $this->reported[$signature] = true;

        $group = self::groupFor($key);

        $this->log($key, $locale, $group);

        foreach ($this->callbacks as $callback) {
            $callback($key, $locale, $group);
        }
    }

    /**
     * Write a report to the configured log target.
     */
    private function log(string $key, string $locale, ?string $group): void
    {
        $target = $this->config->get('lingua.diagnostics.log', false);

        $context = [
            'key' => $key,
            'locale' => $locale,
            'group' => $group,
        ];

        if ($target === true) {
            Log::warning('Lingua: unresolved translation key.', $context);

            return;
        }

        if (is_string($target) && $target !== '') {
            Log::channel($target)->warning('Lingua: unresolved translation key.', $context);
        }
    }
}
