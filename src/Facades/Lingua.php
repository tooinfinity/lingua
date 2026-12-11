<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Facades;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use TooInfinity\Lingua\Lingua as LinguaService;

/**
 * @method static string getLocale(Request|null $request = null)
 * @method static void setLocale(string $locale)
 * @method static array<string> supportedLocales()
 * @method static array<string, mixed> translations()
 * @method static array<string, mixed> translationsFor(array<string> $groups)
 * @method static array<string, mixed> translationGroup(string $group)
 * @method static string choice(string $key, int|float $count, array<string, string|int|float> $replace = [], string|null $locale = null)
 * @method static array<string> availableGroups()
 * @method static void onMissingTranslation(callable $callback)
 * @method static array{locale: string, locales: array<string>, translations: array<string, mixed>, direction: string, isRtl: bool, localeSwitchEndpoint?: string} payload(array<string>|null $groups = null, string|null $locale = null)
 * @method static bool isRtl(?string $locale = null)
 * @method static array<string> getRtlLocales()
 * @method static string getDirection(?string $locale = null)
 *
 * @see LinguaService
 */
final class Lingua extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return LinguaService::class;
    }
}
