<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Tests\Feature;

use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use TooInfinity\Lingua\Http\Middleware\LinguaMiddleware;
use TooInfinity\Lingua\Tests\Fixtures\CustomLocaleController;
use TooInfinity\Lingua\Tests\TestCase;

final class ProviderBootConfigurationTest extends TestCase
{
    /** @var array<string, array<string, mixed>> */
    private const array BOOT_CONFIGURATIONS = [
        'test_disabled_routes_are_absent_after_provider_boot' => [
            'lingua.routes.enabled' => false,
        ],
        'test_route_configuration_is_applied_at_boot' => [
            'lingua.routes.prefix' => 'admin/settings',
            'lingua.controller' => CustomLocaleController::class,
            'lingua.routes.middleware' => ['api', 'auth'],
        ],
        'test_middleware_is_not_added_to_groups_when_auto_registration_is_disabled' => [
            'lingua.middleware.auto_register' => false,
        ],
        'test_middleware_is_added_to_the_configured_group_at_boot' => [
            'lingua.middleware.auto_register' => true,
            'lingua.middleware.group' => 'api',
        ],
    ];

    public function test_disabled_routes_are_absent_after_provider_boot(): void
    {
        expect(Route::has('lingua.locale.update'))->toBeFalse()
            ->and(Route::getRoutes()->getByName('lingua.locale.update'))->toBeNull();
    }

    public function test_route_configuration_is_applied_at_boot(): void
    {
        $route = Route::getRoutes()->getByName('lingua.locale.update');

        expect($route)->not->toBeNull()
            ->and($route->uri())->toBe('admin/settings/locale')
            ->and($route->getActionName())->toBe(CustomLocaleController::class)
            ->and($route->middleware())->toBe(['api', 'auth']);
    }

    public function test_middleware_is_not_added_to_groups_when_auto_registration_is_disabled(): void
    {
        /** @var Router $router */
        $router = $this->app->make(Router::class);
        $middlewareGroups = $router->getMiddlewareGroups();

        expect($middlewareGroups['web'])->not->toContain(LinguaMiddleware::class)
            ->and($router->getMiddleware()['lingua'])->toBe(LinguaMiddleware::class);
    }

    public function test_middleware_is_added_to_the_configured_group_at_boot(): void
    {
        /** @var Router $router */
        $router = $this->app->make(Router::class);
        $middlewareGroups = $router->getMiddlewareGroups();

        expect($middlewareGroups['api'])->toContain(LinguaMiddleware::class)
            ->and($middlewareGroups['web'])->not->toContain(LinguaMiddleware::class);
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set(self::BOOT_CONFIGURATIONS[$this->name()] ?? []);
        $app->make(HttpKernelContract::class);
    }
}
