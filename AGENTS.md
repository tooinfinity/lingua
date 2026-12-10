# Lingua Package Development Guidance

## Package boundaries

Lingua is a reusable Composer package, not a standalone Laravel application. It provides PHP-side locale resolution and translation loading, composes a frontend-neutral translation payload, and shares that payload through Inertia middleware. `@tooinfinity/lingua-react` is a separate, independently published React integration that lives in `packages/lingua-react/`; do not add React-specific behavior or dependencies to this PHP package.

Preserve the existing public API and package boundaries. Avoid application-specific assumptions, unrelated refactoring, and runtime behavior changes outside the requested scope.

## Compatibility and dependencies

- Support PHP 8.4+, Laravel 12 and 13, and Inertia Laravel 2 and 3.
- Confirm installed dependency versions before relying on version-specific APIs; the lock file represents this checkout, not every supported compatibility combination.
- Avoid unnecessary compatibility-breaking changes. Preserve backward compatibility unless a breaking change is explicitly requested.
- Do not introduce dependencies without clear justification. Keep `laravel/boost` in `require-dev`; do not add Laravel or Boost dependencies to `packages/lingua-react`.

## Development conventions

Follow the existing source structure, naming, typing, and formatting conventions. Keep changes minimal and focused. Treat documented behavior, tests, and the current implementation as authoritative; do not invent configuration keys, APIs, or application setup.

## Tests and quality checks

Use the existing Pest and Orchestra Testbench setup for package tests. Add or update focused regression tests when behavior changes, then run the affected tests before broader checks. Use `./vendor/bin/testbench` for package-level Laravel commands; this package does not provide a standalone `artisan` file or an application's database/browser/deployment setup.

Follow the existing Pint, PHPStan, and Rector configuration. Run focused checks first, then the relevant Composer scripts (`composer test` for the complete suite). Do not add redundant tests or standalone verification scripts when existing tests cover the behavior.

## React payload contract

The canonical shared payload fixture is `tests/Fixtures/lingua-contract.json`. Keep the PHP payload and `@tooinfinity/lingua-react` consumer aligned; do not independently change their contract implementations. Any shared-contract behavior change must be verified against both packages. Do not modify `packages/lingua-react` as part of PHP-only work.

## Laravel Boost

Use Boost documentation search when Laravel ecosystem behavior or version-specific APIs need verification, and prefer relevant Boost tools when available and appropriate. Do not assume application-only tools, database configuration, browser tooling, deployment configuration, or a standalone Artisan workflow exist here. Use Orchestra Testbench for package-level Laravel integration testing; the configured Boost MCP command is `php vendor/bin/testbench boost:mcp`.

## Authoritative package documentation

For consumer behavior, consult `README.md` and the relevant guides in `docs/`: `installation.md`, `locale-resolution.md`, `translations.md`, `inertia.md`, and `operations.md`. Check `config/lingua.php`, the implementation under `src/`, and the tests when documentation does not resolve a question.
