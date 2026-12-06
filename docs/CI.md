# Continuous Integration

This document describes the CI workflow (`.github/workflows/tests.yml`) for the `tooinfinity/lingua` package, the quality gates it enforces, and the status checks maintainers should require before merging a pull request.

## Workflow overview

The workflow runs on every push to `main` and on every pull request targeting `main`. It uses least-privilege permissions (`contents: read`) and cancels obsolete in-progress runs for the same branch or pull request via [concurrency](https://docs.github.com/en/actions/using-jobs/using-concurrency).

Third-party actions are pinned to immutable commit SHAs (with version comments) and dependency cache keys include `composer.lock` / `composer.json` hashes so dependency changes always bust the cache.

## Dependency resolution

`composer.lock` is committed to pin the reviewed dependency set used by the stable `validate`, `quality`, and `audit` jobs. Composer installs from the lock file by default; `composer validate --strict` in `validate` ensures the lock remains consistent with `composer.json`, and the audit explicitly uses `--locked`. The lock file is for this repository's CI and development environment; downstream library consumers continue to resolve dependencies from the package constraints in `composer.json`.

The `test` compatibility matrix is intentionally different: it updates dependencies for each Laravel/Inertia combination using `--prefer-lowest` or `--prefer-stable`. This tests the declared compatibility range rather than the committed stable lock-file set.

## Jobs

| Job | Purpose | Runs on |
|-----|---------|---------|
| `validate` | Validates `composer.json` and proves the committed `composer.lock` is consistent and installable (`composer validate --strict` + `composer install`). | `ubuntu-latest`, PHP 8.4 |
| `quality` | Installs the committed lock file and runs the complete project quality suite — the same checks available locally via `composer test`: Pint (`--test`), Pest type coverage (`--exactly=100`), Pest unit tests + coverage (`--coverage --exactly=100`), PHPStan (level `max`), and Rector dry-run. Thresholds are not weakened. | `ubuntu-latest`, PHP 8.4, locked dependencies |
| `test` | Compatibility matrix across PHP 8.4 and 8.5, both supported stacks (Laravel 12.x + Inertia 2.x + Testbench 10.x; Laravel 13.x + Inertia 3.x + Testbench 11.x), Ubuntu and Windows, and `prefer-lowest` and `prefer-stable` dependencies: 16 combinations total. Resolves each set from the manifest, independent of the committed lock file, then runs `composer test:unit`. Job names identify PHP, Laravel, Inertia, OS, and dependency preference so failures identify exactly which combination failed. | matrix |
| `audit` | Installs only production dependencies from the committed lock file and audits the locked production dependency set (`composer install --no-dev`, `composer audit --no-dev --locked`). Dev-tool advisories do not block this production-security gate; they must be triaged separately. | `ubuntu-latest`, PHP 8.4 |

All jobs are independent and run in parallel, so each reports its own failure without being blocked by another job.

## Required status checks before merging

Maintainers should require the following status checks on the `main` branch (via repository branch protection, configured separately):

1. **`Tests / Validate Composer manifest & lock file`** (`validate`)
2. **`Tests / Quality suite (Pint, coverage, type coverage, PHPStan, Rector)`** (`quality`)
3. **`Tests / Tests PHP ... - Laravel ... - Inertia ... - ... - ...`** (`test`) — all 16 matrix combinations across PHP 8.4 and 8.5 must pass
4. **`Tests / Composer dependency security audit`** (`audit`)

Do not merge a pull request unless all required checks are green. If `audit` reports a production dependency vulnerability, either fix it or document a narrowly scoped exception — do not broadly suppress audit findings. Advisories in dev-only tooling are outside this blocking job and should be assessed separately.

## Local parity

The same checks run locally and in CI. They are defined as Composer scripts in `composer.json` and executed by the `composer test` script:

| Check | Command | Enforced threshold |
|-------|---------|--------------------|
| Coding style | `composer lint` (`pint --test`) | — |
| Type coverage | `composer test:type-coverage` | exactly `100%` |
| Unit tests + coverage | `composer test:unit` | exactly `100%` |
| Static analysis | `composer test:types` (`phpstan`, level `max`) | — |
| Rector (dry-run) | `composer test:refactor` | — |

Run every gate at once:
```bash
composer test
```

## Dependabot

Dependabot is configured in `.github/dependabot.yml` to create weekly update pull requests for both **Composer** dependencies and **GitHub Actions** dependencies.

## Scope

CI does not change package runtime behavior, does not introduce unrelated dependencies, and does not upgrade packages solely to satisfy CI. Lock-file synchronization (keeping `composer.lock` consistent with `composer.json`) is the only dependency-file change expected as part of this workflow.
