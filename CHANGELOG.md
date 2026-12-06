# Changelog

All notable changes to Stock. Format: [Keep a Changelog](https://keepachangelog.com/).

## [1.2.0] - 2026-12-07

### Added
- Any allowed user can create a category (web and API); renaming, ordering and deleting stay
  reserved to administrators.
- Extra fields per category (text, number, date, yes/no), defined by administrators or when a
  category is created; values are part of the item, searched and exported in the CSV.
- Loans: items lent to or borrowed from someone, with contact, expected return date, notes and
  history; filters for lent, borrowed, overdue and given-back items; name suggestions.
- Nextcloud notification when a loan is overdue (background job, every 6 hours).
- OCS: `POST /categories`; items carry `extra` and `loans`, categories carry `fields`; the
  capability and the sync answer list the available `features`.

### Changed
- Dates are shown in the Nextcloud language rather than the browser's.
- The app is now called **Stock** (it was FamStock). Its identifier stays `famstock`: data,
  URLs and the API are unchanged.

## [1.1.0] - 2026-12-06

### Added
- Categories are managed by administrators in *Administration settings → Stock*: add, rename,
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
