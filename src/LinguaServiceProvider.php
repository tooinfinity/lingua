<?php

declare(strict_types=1);

namespace TooInfinity\Lingua;

use Closure;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator;
use ReflectionProperty;
use TooInfinity\Lingua\Console\CheckCommand;
use TooInfinity\Lingua\Console\ExportCommand;
use TooInfinity\Lingua\Console\GenerateTypesCommand;
use TooInfinity\Lingua\Console\ImportCommand;
use TooInfinity\Lingua\Console\InstallCommand;
use TooInfinity\Lingua\Facades\Lingua as LinguaFacade;
use TooInfinity\Lingua\Http\Middleware\LinguaMiddleware;
use TooInfinity\Lingua\Support\Diagnostics\MissingTranslationDiagnostics;

final class LinguaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/lingua.php', 'lingua');

        /** @var ConfigRepository $config */
        $config = $this->app->make(ConfigRepository::class);

        /** @var string $applicationDefaultLocale */
        $applicationDefaultLocale = $config->get('app.locale', 'en');

        // Request-scoped so deduplication resets for each request lifecycle.
        $this->app->scoped(MissingTranslationDiagnostics::class);

        $this->app->singleton(
            Lingua::class,
            fn (Application $app): Lingua => new Lingua(
                $app,
                applicationDefaultLocale: $applicationDefaultLocale,
            ),
        );

        // Register facade alias
        $loader = AliasLoader::getInstance();
        $loader->alias('Lingua', LinguaFacade::class);
    }

    /**
     * @throws BindingResolutionException
     */
    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/lingua.php' => config_path('lingua.php'),
        ], 'lingua-config');

        // Only load routes if enabled in config
        if (config('lingua.routes.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }

        $this->registerMiddleware();
        $this->registerMissingTranslationDiagnostics();

        if ($this->app->runningInConsole()) {
            $this->commands([
                CheckCommand::class,
                ExportCommand::class,
                GenerateTypesCommand::class,
                ImportCommand::class,
                InstallCommand::class,
            ]);
        }
    }

    /**
     * Report unresolved keys from Laravel's translator when diagnostics are enabled.
     *
     * A callback the application already registered on the translator keeps
     * working: Lingua reports the key and returns that callback's result. When
     * no callback exists, Lingua returns null so Laravel keeps its existing
     * behavior of returning the requested key unchanged.
     */
    private function registerMissingTranslationDiagnostics(): void
    {
        if (config('lingua.diagnostics.enabled', false) !== true) {
            return;
        }

        /** @var Translator $translator */
        $translator = $this->app->make('translator');

        $existingCallback = $this->existingMissingKeyCallback($translator);

        $translator->handleMissingKeysUsing(
            function (string $key, array $replace, ?string $locale, bool $fallback = true) use ($existingCallback): mixed {
                /** @var MissingTranslationDiagnostics $diagnostics */
                $diagnostics = $this->app->make(MissingTranslationDiagnostics::class);

                $diagnostics->report($key, $locale ?? $this->app->getLocale());

                if (! $existingCallback instanceof Closure) {
                    return null;
                }

                return $existingCallback($key, $replace, $locale, $fallback);
            },
        );
    }

    /**
     * Read the missing-key callback Laravel's translator already holds, if any.
     *
     * The translator exposes no getter for this callback, so the protected
     * property is read directly.
     */
    private function existingMissingKeyCallback(Translator $translator): ?Closure
    {
        $callback = new ReflectionProperty($translator, 'missingTranslationKeyCallback')->getValue($translator);

        return is_callable($callback) ? $callback(...) : null;
    }

    /**
     * Register the middleware alias and optionally auto-register to a middleware group.
     *
     * @throws BindingResolutionException
     */
    private function registerMiddleware(): void
    {
        /** @var Router $router */
        $router = $this->app->make(Router::class);

        // Always register the middleware alias for manual usage
        $router->aliasMiddleware('lingua', LinguaMiddleware::class);

        // Auto-register middleware to the specified group if enabled
        if (config('lingua.middleware.auto_register', true)) {
            /** @var string $group */
            $group = config('lingua.middleware.group', 'web');
            $router->pushMiddlewareToGroup($group, LinguaMiddleware::class);
        }
    }
}
