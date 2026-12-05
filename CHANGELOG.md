# Changelog

All notable changes to FamStock. Format: [Keep a Changelog](https://keepachangelog.com/).

## [1.1.0] - 2026-12-06

### Added
- Categories are managed by administrators in *Administration settings → FamStock*: add, rename,
  icon, size label and hint, order; a category can only be deleted when empty.
- The allowed group can be chosen in the administration settings.
- OCS API (`/ocs/v2.php/apps/famstock/api/v1`) for mobile clients: incremental sync with deletions,
  item revisions and conflict detection (HTTP 409), `famstock` capability.
- English and French translations.
- Printable QR labels; scanning one opens the item (`/apps/famstock/item/{id}`).

### Changed
- Default categories (shoes, bikes, skis, ski boots) are created at installation in the server language.

## [1.0.0] - 2026-12-05

### Added
- First release: shared family inventory of shoes, bikes, skis and ski boots with owner, size,
  quantity, location, condition, purchase date and price, notes and a photo; CSV export.
