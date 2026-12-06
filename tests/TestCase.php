<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Tests;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase as Orchestra;
use Override;
use Random\RandomException;
use TooInfinity\Lingua\LinguaServiceProvider;

abstract class TestCase extends Orchestra
{
    private ?string $translationFixturePath = null;

    #[Override]
    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            if ($this->translationFixturePath !== null) {
                (new Filesystem)->deleteDirectory($this->translationFixturePath);
                $this->translationFixturePath = null;
            }
        }
    }

    protected function getPackageProviders($app): array
    {
        return [
            LinguaServiceProvider::class,
        ];
    }

    /**
     * @throws RandomException
     */
    protected function defineEnvironment($app): void
    {
        $this->translationFixturePath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lingua-test-'.bin2hex(random_bytes(16));
        $app->useLangPath($this->translationFixturePath);

        /** @var Repository $config */
        $config = $app['config'];

        $config->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $config->set('app.locale', 'en');
        $config->set('lingua.locales', ['en', 'fr', 'es']);
        $config->set('lingua.default');
    }
}
