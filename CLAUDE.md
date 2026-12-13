# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Normalizer transformers (`ang3/php-etl-normalizer-transformer`), namespace `Ang3\Component\ETL\Bridge\Normalizer\`: a bridge of the ETL engine `ang3/php-etl-engine` (sibling repository `../php-etl-engine`). Requires PHP >= 8.2. It provides named transformers (`Ang3\Component\ETL\Contract\FieldTransformerInterface`) relying on the normalizers of ang3/php-normalizer as transformers: options described from their constructors, errors translated into the errors of the engine.

During development, the engine is read from the sibling repository (path repository in `composer.json`, volume in `compose.yaml`): replace it by the released version before publishing.

## Language

- Always communicate with the user in French unless explicitly asked otherwise.
- Explanations, plans, reviews, summaries, questions and status updates must be written in French.
- All source code must remain in English.
- All identifiers, class names, method names, variable names, comments, PHPDoc and technical code documentation must remain in English.
- Keep literal command output, error messages and third-party messages in their original language when quoting them.
- Git commit messages must remain in English if a commit is explicitly requested.

## Commands

Run natively (composer deps are already vendored) or inside the Docker PHP container via `make bash`.

```bash
composer install              # install dependencies

bin/check-code                # static analysis: vendor/bin/phpstan analyse src (level: max, see phpstan.neon)
bin/fix-code                  # code style: vendor/bin/php-cs-fixer fix src, then tests
bin/test                      # vendor/bin/phpunit
```

All three scripts forward extra args (`"$@"`) to the underlying tool, e.g. `bin/check-code --no-progress` or `bin/test --filter=SomeTest`.

Tests live under `tests/` (PSR-4 `Ang3\Component\ETL\Bridge\Normalizer\Tests\`, mirroring `src/`'s structure), configured by `phpunit.xml.dist` (PHPUnit 11, via `symfony/test-pack`). `phpstan.neon`'s `paths` only cover `src/` — test code isn't statically analyzed.

Docker (optional, local dev environment): `make build`, `make up`, `make bash` (shell into the `php` container), `make down`, `make logs`.

CI (`.github/workflows/ci.yml`) runs on every push to `main` and every PR: `tests` (PHPUnit, matrix PHP 8.2/8.3/8.4), `static-analysis` (`bin/check-code`) and `code-style` (`bin/fix-code --dry-run --diff`), each as a separate job on PHP 8.2 unless matrixed.

## Rules

- Follow the conventions of the engine: options schemas validated before the first row, stateless transformers, null returned unchanged, validation errors (`InvalidFieldValueException`) with structured details (`transformer`, `reason`...), constant memory.
- Do not use the classes of the engine marked `@internal`.
- Keep the cookbook in `docs/en/` and `docs/fr/` up to date, and record every user-facing change in `CHANGELOG.md`.
- Examples stay generic: no vocabulary from a consumer's business domain.

## Code style

- Prefer `readonly` classes/properties and constructor promotion, matching existing code.
- `.php-cs-fixer.dist.php` applies `@Symfony` rules plus a required license header on every file; run `bin/fix-code` rather than hand-formatting.
- `phpstan.neon` runs at `level: max` against `src/` only, with `treatPhpDocTypesAsCertain: false`.
- Stay compatible with PHP 8.2 (no typed class constants, readonly anonymous classes, property hooks...): the Docker image runs PHP 8.2.
- No new Composer dependency nor mandatory PHP extension.
- The library is not released yet: prefer a clean design over backward compatibility.
