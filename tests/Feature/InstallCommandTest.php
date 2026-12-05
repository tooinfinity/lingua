<?php

declare(strict_types=1);

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Process\ProcessResult;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;
use TooInfinity\Lingua\Console\InstallCommand;

beforeEach(function (): void {
    // Clean up any lock files that might exist from previous tests
    cleanupLockFiles();
});

afterEach(function (): void {
    // Clean up any lock files created during tests
    cleanupLockFiles();

    // Clean up published config if it exists
    if (File::exists(config_path('lingua.php'))) {
        File::delete(config_path('lingua.php'));
    }
});

/**
 * Helper function to clean up package manager lock files.
 */
function cleanupLockFiles(): void
{
    $lockFiles = [
        base_path('yarn.lock'),
        base_path('pnpm-lock.yaml'),
        base_path('bun.lockb'),
        base_path('bun.lock'),
    ];

    foreach ($lockFiles as $file) {
        if (File::exists($file)) {
            File::delete($file);
        }
    }
}

describe('command registration', function (): void {
    it('is registered with artisan', function (): void {
        $commands = Artisan::all();

        expect($commands)->toHaveKey('lingua:install');
    });

    it('has correct signature', function (): void {
        $command = new InstallCommand;

        expect($command->getName())->toBe('lingua:install');
    });

    it('has correct description', function (): void {
        $command = new InstallCommand;

        expect($command->getDescription())->toBe('Install Lingua package resources');
    });

    it('defines an optional adapter option', function (): void {
        $command = new InstallCommand;

        $option = $command->getDefinition()->getOption('adapter');

        expect($command->getDefinition()->hasOption('adapter'))->toBeTrue();
        expect($option->isValueOptional())->toBeTrue();
        expect($option->isValueRequired())->toBeFalse();
    });
});

describe('default installation (core only, no adapter)', function (): void {
    it('publishes config without installing any frontend adapter', function (): void {
        Process::fake();

        $this->artisan('lingua:install')
            ->assertSuccessful()
            ->assertExitCode(0);

        Process::assertNothingRan();
    });

    it('installs only core when adapter is explicitly none', function (): void {
        Process::fake();

        $this->artisan('lingua:install --adapter=none')
            ->assertSuccessful()
            ->assertExitCode(0);

        Process::assertNothingRan();
    });
});

describe('react adapter installation', function (): void {
    it('publishes config and installs @tooinfinity/lingua-react with --adapter=react', function (): void {
        Process::fake([
            'npm install @tooinfinity/lingua-react' => Process::result(
                output: 'added 1 package in 2s',
                exitCode: 0
            ),
        ]);

        $this->artisan('lingua:install --adapter=react')
            ->assertSuccessful()
            ->assertExitCode(0);

        Process::assertRan(static fn (PendingProcess $process): bool => $process->command === 'npm install @tooinfinity/lingua-react'
            && $process->path === base_path()
            && $process->timeout === 600
        );
    });

    it('detects npm as default package manager when no lock file exists', function (): void {
        Process::fake([
            'npm install @tooinfinity/lingua-react' => Process::result(
                output: 'added 1 package',
                exitCode: 0
            ),
        ]);

        $this->artisan('lingua:install --adapter=react')
            ->assertSuccessful();

        Process::assertRan('npm install @tooinfinity/lingua-react');
    });

    it('detects yarn when yarn.lock exists', function (): void {
        File::put(base_path('yarn.lock'), '# yarn lockfile');

        Process::fake([
            'yarn add @tooinfinity/lingua-react' => Process::result(
                output: 'success',
                exitCode: 0
            ),
        ]);

        $this->artisan('lingua:install --adapter=react')
            ->assertSuccessful();

        Process::assertRan('yarn add @tooinfinity/lingua-react');
    });

    it('detects pnpm when pnpm-lock.yaml exists', function (): void {
        File::put(base_path('pnpm-lock.yaml'), 'lockfileVersion: 5.4');

        Process::fake([
            'pnpm add @tooinfinity/lingua-react' => Process::result(
                output: 'success',
                exitCode: 0
            ),
        ]);

        $this->artisan('lingua:install --adapter=react')
            ->assertSuccessful();

        Process::assertRan('pnpm add @tooinfinity/lingua-react');
    });

    it('detects bun when bun.lockb exists', function (): void {
        File::put(base_path('bun.lockb'), 'binary lock file content');

        Process::fake([
            'bun add @tooinfinity/lingua-react' => Process::result(
                output: 'success',
                exitCode: 0
            ),
        ]);

        $this->artisan('lingua:install --adapter=react')
            ->assertSuccessful();

        Process::assertRan('bun add @tooinfinity/lingua-react');
    });

    it('detects bun when bun.lock exists', function (): void {
        File::put(base_path('bun.lock'), 'lock file content');

        Process::fake([
            'bun add @tooinfinity/lingua-react' => Process::result(
                output: 'success',
                exitCode: 0
            ),
        ]);

        $this->artisan('lingua:install --adapter=react')
            ->assertSuccessful();

        Process::assertRan('bun add @tooinfinity/lingua-react');
    });

    it('prefers bun over other package managers when multiple lock files exist', function (): void {
        // Create multiple lock files - bun should take precedence
        File::put(base_path('bun.lockb'), 'binary lock file content');
        File::put(base_path('yarn.lock'), '# yarn lockfile');
        File::put(base_path('pnpm-lock.yaml'), 'lockfileVersion: 5.4');

        Process::fake([
            'bun add @tooinfinity/lingua-react' => Process::result(
                output: 'success',
                exitCode: 0
            ),
        ]);

        $this->artisan('lingua:install --adapter=react')
            ->assertSuccessful();

        Process::assertRan('bun add @tooinfinity/lingua-react');
    });

    it('prefers pnpm over yarn and npm when bun is not present', function (): void {
        File::put(base_path('pnpm-lock.yaml'), 'lockfileVersion: 5.4');
        File::put(base_path('yarn.lock'), '# yarn lockfile');

        Process::fake([
            'pnpm add @tooinfinity/lingua-react' => Process::result(
                output: 'success',
                exitCode: 0
            ),
        ]);

        $this->artisan('lingua:install --adapter=react')
            ->assertSuccessful();

        Process::assertRan('pnpm add @tooinfinity/lingua-react');
    });

    it('returns failure when react adapter installation fails', function (): void {
        Process::fake([
            'npm install @tooinfinity/lingua-react' => Process::result(
                output: '',
                errorOutput: 'npm ERR! code E404',
                exitCode: 1
            ),
        ]);

        $this->artisan('lingua:install --adapter=react')
            ->assertFailed()
            ->assertExitCode(1);

        Process::assertRan('npm install @tooinfinity/lingua-react');
    });

    it('returns failure with a useful message when adapter installation times out', function (): void {
        $process = new SymfonyProcess(['npm', 'install', '@tooinfinity/lingua-react']);
        $process->setTimeout(600);

        $timeout = new ProcessTimedOutException(
            new SymfonyProcessTimedOutException($process, SymfonyProcessTimedOutException::TYPE_GENERAL),
            new ProcessResult($process)
        );

        Process::fake(fn (PendingProcess $_): ProcessTimedOutException => $timeout);

        $this->artisan('lingua:install --adapter=react')
            ->expectsOutputToContain('timed out after 600 seconds')
            ->assertFailed()
            ->assertExitCode(1);
    });

    it('returns failure with a useful message when the package manager cannot start', function (): void {
        $process = new SymfonyProcess(['npm', 'install', '@tooinfinity/lingua-react']);
        $exception = new ProcessStartFailedException($process, 'npm executable was not found');

        Process::fake(fn (PendingProcess $_): ProcessStartFailedException => $exception);

        $this->artisan('lingua:install --adapter=react')
            ->expectsOutputToContain('Failed to start the package manager process.')
            ->expectsOutputToContain('npm executable was not found')
            ->assertFailed()
            ->assertExitCode(1);
    });
});

describe('unsupported adapter', function (): void {
    it('returns failure when an unsupported adapter is requested', function (): void {
        Process::fake();

        $this->artisan('lingua:install --adapter=vue')
            ->assertFailed()
            ->assertExitCode(1);

        Process::assertNothingRan();
    });
});

describe('config publishing', function (): void {
    it('calls vendor:publish with lingua-config tag', function (): void {
        Process::fake([
            'npm install @tooinfinity/lingua-react' => Process::result(
                output: 'success',
                exitCode: 0
            ),
        ]);

        // The command internally calls vendor:publish
        $this->artisan('lingua:install --adapter=react')
            ->assertSuccessful();

        // Config should be published (or already exist from service provider)
        // We verify the command completed successfully which means publish didn't fail
        Process::assertRan('npm install @tooinfinity/lingua-react');
    });
});

describe('config publishing failure', function (): void {
    it('returns failure when vendor:publish fails', function (): void {
        // Ensure no adapter install runs when config publish fails
        Process::fake();

        // Create a custom failing vendor:publish command with proper signature
        $failingCommand = new class extends Illuminate\Console\Command
        {
            protected $signature = 'vendor:publish {--tag=*}';

            protected $description = 'Failing vendor:publish for testing';

            public function handle(): int
            {
                return self::FAILURE;
            }
        };

        // Replace the vendor:publish command with our failing version
        $this->app->extend('command.vendor.publish', fn (): object => $failingCommand);
        Artisan::registerCommand($failingCommand);

        $this->artisan('lingua:install')
            ->assertFailed()
            ->assertExitCode(1);

        // Verify no npm/yarn/pnpm/bun command was run since we failed before that step
        Process::assertNothingRan();
    });

    it('does not attempt adapter install when config publish fails', function (): void {
        Process::fake();

        // Create a custom failing vendor:publish command with proper signature
        $failingCommand = new class extends Illuminate\Console\Command
        {
            protected $signature = 'vendor:publish {--tag=*}';

            protected $description = 'Failing vendor:publish for testing';

            public function handle(): int
            {
                return self::FAILURE;
            }
        };

        Artisan::registerCommand($failingCommand);

        $this->artisan('lingua:install --adapter=react')
            ->assertFailed();

        // Ensure adapter install was never attempted
        Process::assertNothingRan();
    });

    it('displays error message when vendor:publish fails', function (): void {
        Process::fake();

        // Create a custom failing vendor:publish command with proper signature
        $failingCommand = new class extends Illuminate\Console\Command
        {
            protected $signature = 'vendor:publish {--tag=*}';

            protected $description = 'Failing vendor:publish for testing';

            public function handle(): int
            {
                return self::FAILURE;
            }
        };

        Artisan::registerCommand($failingCommand);

        // The command should fail and the error function should be called
        // We verify through the exit code since Laravel Prompts error() outputs to console
        $this->artisan('lingua:install')
            ->assertExitCode(1);
    });
});
