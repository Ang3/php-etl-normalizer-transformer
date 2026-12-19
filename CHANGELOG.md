# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). Until 1.0, minor versions may contain breaking changes.

## [0.2.1] - 2026-12-19

### Changed

- Supports `ang3/php-etl-engine` 0.3.

## [0.2.0] - 2026-12-14

### Changed

- Requires `ang3/php-etl-engine` 0.2: the enums of the normalizers, and their lists (`list<PhoneType>` in the PHPDoc),
  are described as enum options of the engine, resolved as cases.
- Compatible with `ang3/php-normalizer` 0.2.

## [0.1.0] - 2026-12-14

First release.

### Added

- `NormalizerTransformer`: any normalizer of ang3/php-normalizer as a named transformer, with its options described
  from its constructor (`NormalizerDescriber`), checked before the first row by the normalizer itself, and built once
  per set of options (`NormalizerFactory`).
- `parameters_from_fields`: parameters read on each row, within a bounded cache of normalizers.
- Errors of the normalizers translated into the errors of the engine.
- `NormalizerTransformers`: the generic normalizers under their usual names, and registration on a pipeline builder.

[0.2.0]: https://github.com/Ang3/php-etl-normalizer-transformer/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/Ang3/php-etl-normalizer-transformer/releases/tag/v0.1.0
