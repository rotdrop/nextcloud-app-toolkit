# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](http://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 2026-12-17

### Added
- Add source references and optional package-scoped exclusions to translation
  extraction.
- Add a translation template and German translations.
- Add per-user GroupFolders metadata lookup and serializer traversal exclusions.
- Support Nextcloud 35 command authentication input.

### Changed
- Use public OCP APIs for services with public equivalents and connection type
  providers for DBAL type registration.
- Improve Unicode-aware camel-case conversion and use positional translation
  placeholders.

### Fixed
- Recover MIME extensions from dotted basenames and correct exception
  middleware option keys and duplicate colons in console login prompts.

## [1.0.0] - 2026-10-30

### Changed
- Mark the toolkit's public API as stable.

## [0.1.0] - 2026-10-27

### Added
- Initial versioned release of the toolkit, to be consumed as a Composer
  package by Nextcloud apps.

[Unreleased]: https://github.com/rotdrop/nextcloud-app-toolkit/compare/v1.1.0...HEAD
[1.1.0]: https://github.com/rotdrop/nextcloud-app-toolkit/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/rotdrop/nextcloud-app-toolkit/releases/tag/v1.0.0
[0.1.0]: https://github.com/rotdrop/nextcloud-app-toolkit/releases/tag/v0.1.0
