<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

use function Orchestra\Testbench\default_skeleton_path;

it('uses an isolated language directory outside the Testbench skeleton', function (): void {
    $skeletonLangPath = default_skeleton_path('lang');

    if (! is_string($skeletonLangPath)) {
        throw new RuntimeException('Testbench skeleton language directory is unavailable.');
    }

    expect(lang_path())
        ->not->toBe($skeletonLangPath)
        ->and(str_starts_with(lang_path(), sys_get_temp_dir().DIRECTORY_SEPARATOR))->toBeTrue();

    $skeletonFiles = array_map(
        static fn (SplFileInfo $file): string => $file->getRelativePathname().':'.hash_file('sha256', $file->getPathname()),
        File::allFiles($skeletonLangPath),
    );

    File::ensureDirectoryExists(lang_path('en'));
    File::put(lang_path('en/isolation.php'), '<?php return ["isolated" => true];');

    $currentSkeletonFiles = array_map(
        static fn (SplFileInfo $file): string => $file->getRelativePathname().':'.hash_file('sha256', $file->getPathname()),
        File::allFiles($skeletonLangPath),
    );

    expect(File::exists($skeletonLangPath.'/en/isolation.php'))
        ->toBeFalse()
        ->and($currentSkeletonFiles)->toBe($skeletonFiles);
});
