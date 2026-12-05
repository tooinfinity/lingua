<?php

declare(strict_types=1);

namespace TooInfinity\Lingua\Console;

use Illuminate\Console\Command;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\RuntimeException as ProcessRuntimeException;

use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\spin;

/**
 * Artisan command to install Lingua package resources.
 *
 * The core installer only handles Laravel-side setup (publishing configuration).
 * Framework-specific adapters (e.g. React) are installed explicitly via the
 * `--adapter` option so the core package never forces a frontend dependency.
 */
final class InstallCommand extends Command
{
    private const int INSTALL_TIMEOUT_SECONDS = 600;

    /**
     * The name and signature of the console command.
     */
    protected $signature = 'lingua:install {--adapter= : Install a frontend adapter (e.g. react)}';

    /**
     * The console command description.
     */
    protected $description = 'Install Lingua package resources';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->publishConfig()) {
            return self::FAILURE;
        }

        if (! $this->installAdapter()) {
            return self::FAILURE;
        }

        $this->newLine();
        info('Lingua has been installed successfully!');

        return self::SUCCESS;
    }

    /**
     * Publish the Lingua configuration file.
     */
    private function publishConfig(): bool
    {
        info('Publishing Lingua configuration...');

        $result = $this->call('vendor:publish', [
            '--tag' => 'lingua-config',
        ]);

        if ($result !== self::SUCCESS) {
            error('Failed to publish configuration.');

            return false;
        }

        info('Configuration published successfully.');
        $this->newLine();

        return true;
    }

    /**
     * Install the requested frontend adapter, if any.
     */
    private function installAdapter(): bool
    {
        $adapter = $this->option('adapter');

        if ($adapter === null || $adapter === 'none') {
            return true;
        }

        if ($adapter !== 'react') {
            error('Unsupported adapter. Supported adapters: react.');

            return false;
        }

        return $this->installReactAdapter();
    }

    /**
     * Install the @tooinfinity/lingua-react npm package.
     */
    private function installReactAdapter(): bool
    {
        info('Detecting package manager...');

        $packageManager = $this->detectPackageManager();

        info(sprintf('Using %s to install @tooinfinity/lingua-react...', $packageManager));

        $command = $this->buildInstallCommand($packageManager);

        try {
            $result = spin(
                callback: fn () => Process::path(base_path())
                    ->timeout(self::INSTALL_TIMEOUT_SECONDS)
                    ->run($command),
                message: 'Installing npm package...'
            );
        } catch (ProcessTimedOutException $exception) {
            error(sprintf(
                'Failed to install @tooinfinity/lingua-react: the package manager timed out after %s seconds.',
                $exception->exceededTimeout()
            ));

            return false;
        } catch (ProcessRuntimeException $exception) {
            error('Failed to start the package manager process.');
            error($exception->getMessage());

            return false;
        }

        if (! $result->successful()) {
            error('Failed to install @tooinfinity/lingua-react.');
            error($result->errorOutput());

            return false;
        }

        info('Package installed successfully.');

        return true;
    }

    /**
     * Detect the package manager by checking for lock files.
     */
    private function detectPackageManager(): string
    {
        $basePath = base_path();

        // Check lock files in order of preference
        if (file_exists($basePath.'/bun.lockb') || file_exists($basePath.'/bun.lock')) {
            return 'bun';
        }

        if (file_exists($basePath.'/pnpm-lock.yaml')) {
            return 'pnpm';
        }

        if (file_exists($basePath.'/yarn.lock')) {
            return 'yarn';
        }

        // Default to npm (also covers package-lock.json)
        return 'npm';
    }

    /**
     * Build the install command for the detected package manager.
     */
    private function buildInstallCommand(string $packageManager): string
    {
        $package = '@tooinfinity/lingua-react';

        return match ($packageManager) {
            'bun' => 'bun add '.$package,
            'pnpm' => 'pnpm add '.$package,
            'yarn' => 'yarn add '.$package,
            default => 'npm install '.$package,
        };
    }
}
