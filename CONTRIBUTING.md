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
