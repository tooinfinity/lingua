# CONTRIBUTING

Contributions are welcome, and are accepted via pull requests.
Please review these guidelines before submitting any pull requests.

## Process

1. Fork the project
1. Create a new branch
1. Code, test, commit and push
1. Open a pull request detailing your changes. Make sure to follow the [template](.github/PULL_REQUEST_TEMPLATE.md)

## Guidelines

* Please ensure the coding style running `composer lint`.
* Send a coherent commit history, making sure each individual commit in your pull request is meaningful.
* You may need to [rebase](https://git-scm.com/book/en/v2/Git-Branching-Rebasing) to avoid merge conflicts.
* Please remember that we follow [SemVer](http://semver.org/).

## Setup

Clone your fork, then install the dev dependencies:
```bash
composer install
```

## Repository layout

The repository contains two packages. They build, test, and release
independently, so only install and run what your change needs.

| Package | Path | Toolchain |
|---------|------|-----------|
| `tooinfinity/lingua` (Laravel) | repository root | Composer, Pest, Testbench |
| `@tooinfinity/lingua-react` (npm) | `packages/lingua-react/` | npm, TypeScript, Vite, Vitest |

Open pull requests against `main` and change only the package your change
affects. Do not change the shared payload contract in one package without the
other; both packages are checked against `tests/Fixtures/lingua-contract.json`.

## React package

Work in the package directory:

```bash
cd packages/lingua-react
npm ci
npm run typecheck
npm run test
npm run build
```

Do not commit `packages/lingua-react/dist/` or `node_modules/`; both are ignored.
## Quality gates

The same checks run locally and in CI. They are defined as Composer scripts in `composer.json` and executed by the `test` script:

| Check | Command | Enforced threshold |
|-------|---------|--------------------|
| Coding style | `composer lint` | — |
| Type coverage | `composer test:type-coverage` | exactly 100% |
| Unit tests + coverage | `composer test:unit` | exactly 100% |
| Static analysis | `composer test:types` | — |
| Rector (dry-run) | `composer test:refactor` | — |

Run every gate at once:
```bash
composer test
```

Run an individual gate:
```bash
composer lint
composer test:type-coverage
composer test:unit
composer test:types
composer test:refactor
```

## Continuous integration

The always-running `CI` workflow (`.github/workflows/required-checks.yml`)
detects which package a change touches, then calls `.github/workflows/tests.yml`
for the root package or `.github/workflows/lingua-react.yml` for
`packages/lingua-react/`. Branch protection requires only one check:
`CI / All required checks`. See [docs/CI.md](docs/CI.md) for the change rules and
the jobs of each workflow.
