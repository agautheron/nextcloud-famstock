# Changelog

All notable changes to Stock. Format: [Keep a Changelog](https://keepachangelog.com/).

## [Unreleased]

### Changed
- The README and the app description now state that most of the code was written with an AI
  assistant (#10).

## [1.4.0] - 2026-12-24

### Added
- **Books** category with a **Type** list (Novel, Paperback, Graphic novel, Comic book, Manga,
  Children's book, Non-fiction) that filters the category tab. On upgrade the list is added to the
  book category you already have (« Livres », « Books »…), unless it has a field with the key `type`;
  the category is only created if there is none.
  Like any list of choices, it is edited in *Administration settings → Stock → Fields*.
- OCS: `PUT /categories/{id}` lets administrators change a category and its lists of choices, used by
  Nextcloud Stock 1.2 for Android; the `edit-categories` feature is announced to them only.

## [1.2.1] - 2026-12-13

### Changed
- Development: static analysis moves to Psalm 7 (`psalm/phar` ^7.24).

### Fixed
- Unknown notifications are rejected with Nextcloud's `UnknownNotificationException` when it
  exists (Nextcloud 30+), with a check that recent Psalm versions accept.
- Import: rows sent by the browser are typed as they arrive, and extra fields with a list of
  choices keep their options in the API's text summary types.

## [1.3.0] - 2026-12-08

### Added
- List view: a compact table next to the cards, sortable by name, owner, size, category, location,
  condition, purchase date, price or last change, ascending or descending; the choice is remembered
  on the device.
- New extra field type **list of choices**; in a category tab each list becomes a filter.
- Shoes get a **Type** (Sport, City, Hiking, Beach) and a **Season** (Summer, Winter, Mid-season,
  All seasons), also added on upgrade when the shoes category has no field with these keys.
- **Other** category, created on install and upgrade: it can be renamed but not deleted, and it
  receives imported items whose category is unknown.
- Import from a CSV, XLSX or ODS file, with automatic column mapping (French or English headers,
  same as the export), a per-line preview of errors, and conversion of dates, prices and conditions.
  Import always adds new items.
- The capability and the sync answer list the `choice-fields` feature.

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
