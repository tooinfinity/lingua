# Continuous Integration

The repository validates two packages with one always-running workflow that calls two package workflows:

| Workflow | File | Role |
|----------|------|------|
| `CI` | `.github/workflows/required-checks.yml` | Runs on every push to `main` and every pull request. Detects which package a change touches, calls the matching package workflows, and reports the single required check `CI / All required checks`. |
| `Tests` | `.github/workflows/tests.yml` | Laravel package checks (`tooinfinity/lingua`, repository root). Reusable: called only when Laravel files change. |
| `Lingua React` | `.github/workflows/lingua-react.yml` | Adapter checks (`@tooinfinity/lingua-react`, `packages/lingua-react/`). Reusable: called only when React files change. |

| Release workflow | File | Role |
|------------------|------|------|
| `Publish lingua-react to npm` | `.github/workflows/lingua-react-publish.yml` | Publishes the adapter for a `lingua-react-v<version>` release tag, or a manual run from `main`. Never publishes from a Laravel release tag (see [Releasing](#releasing)). |

This document describes the gate first, then the Laravel and React package workflows. The two package workflows stay independent: a change in one package does not run the other package's jobs.

## The required check

GitHub branch protection cannot require different status checks for different sets of changed files, and a required check that never starts blocks the merge. Path filters on the package workflows would therefore make required checks unreliable.

Instead, `CI` always runs and does the filtering itself:

| Change | Package workflows that run |
|--------|---------------------------|
| `src/**`, `config/**`, `routes/**`, `resources/**`, `tests/**`, `composer.json`, `composer.lock`, or the PHP tooling files | `Tests` |
| `packages/lingua-react/**` or `tests/Fixtures/lingua-*.json` | `Lingua React` |
| `.github/workflows/**` | Both |
| Anything else, such as documentation | Neither; the required check still passes |

The gate job `All required checks` runs even when both package workflows are skipped, and it fails if the detection job or any started package workflow did not succeed. Require only `CI / All required checks` in branch protection.

## Laravel workflow

### Workflow overview

The workflow runs when `CI` calls it, which happens when a change touches the root package. Changes under `packages/lingua-react/` do not start it. It uses least-privilege permissions (`contents: read`). Obsolete in-progress runs for the same branch or pull request are cancelled by the [concurrency](https://docs.github.com/en/actions/using-jobs/using-concurrency) group in `required-checks.yml`.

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

### Required status checks before merging

Require one check on `main` (via repository branch protection, configured separately): **`CI / All required checks`**. It covers `validate`, `quality`, the 16-combination `test` matrix, and `audit` whenever the Laravel workflow runs, and it passes when a pull request needs neither package workflow.

Do not merge a pull request unless that check is green. If `audit` reports a production dependency vulnerability, either fix it or document a narrowly scoped exception — do not broadly suppress audit findings. Advisories in dev-only tooling are outside this blocking job and should be assessed separately.

## React workflow

`.github/workflows/lingua-react.yml` is called by `CI` when a change touches `packages/lingua-react/` or the shared contract fixture, and it runs with `packages/lingua-react` as the working directory.

| Job | Purpose |
|-----|---------|
| `contract-fixture` | Compares the adapter's test fixtures with the canonical PHP fixtures: `cmp tests/Fixtures/lingua-contract.json packages/lingua-react/tests/fixtures/lingua-contract.json` and, for the shared plural contract, `cmp tests/Fixtures/lingua-plural-contract.json packages/lingua-react/tests/fixtures/lingua-plural-contract.json`. The fixtures stay owned by the PHP package, so a change to either `tests/Fixtures/lingua-*.json` file also runs this workflow. |
| `test` | Installs from `package-lock.json` (`npm ci`), then runs `npm run typecheck`, `npm run test`, and `npm run build` on Node 20/22/24 across the Inertia 2 × React 18/19 and Inertia 3 × React 19 matrix. |
| `package-validation` | Packs the tarball with `npm pack`, verifies the ESM runtime and declarations are present and no CJS bundle ships, then installs the tarball in a clean consumer and imports the package name. |
| `audit` | Runs `npm audit --omit=dev` against the locked tree. |

The npm package keeps its own `package-lock.json` inside `packages/lingua-react/`. There is no root JavaScript workspace and no second lock file, so Composer and npm stay independent.

### Required status checks for React changes

Do not require the React job names in branch protection. `CI / All required checks` already fails when any started `Lingua React` job fails, and it still passes for a pull request that needs no React job. Adding the individual React jobs would also block pull requests that never start them.

## Releasing

Both packages release from this repository and never from one another:

| Package | Tag | Release path |
|---------|-----|--------------|
| Laravel | `v<version>` | Push the tag. Packagist reads the root `composer.json` and the exported archive. |
| npm adapter | `lingua-react-v<version>` | Publish a GitHub release with that tag. `Publish lingua-react to npm` runs in `packages/lingua-react` and publishes with `NPM_TOKEN`. |

The npm publish job is skipped for any other tag, so a Laravel release cannot publish the adapter. A manual run of `Publish lingua-react to npm` publishes only from `main`; a dispatch from any other branch is skipped, so unreviewed branch code cannot reach npm. The `version-skew-check` job runs only after a publish that succeeded.

The `packages/` directory is marked `export-ignore` in `.gitattributes`, so the Composer archive excludes the React package.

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
