# Changelog

All notable changes to this project will be documented in this file.

## [1.2.1] - 2026-11-27

### Fixed
- `persist()` of an existing entity now writes NULL into nullable columns whose property is null (`toArray()` skips null, so a cleared field used to keep its old value). An update with nothing to write returns 0 instead of an invalid `UPDATE`.

## [1.2.0] - 2026-01-12

### Fixed
- Update return types in `get()` and `getByUrl()` methods to use generic type T

## [1.1.0] - 2026-01-05

### Added
- Added default `delete()` method

## [1.0.0] - 2025-12-31

### Changed
- Changed prefix from Nws to Neonus

### Initial
- Initial commit
