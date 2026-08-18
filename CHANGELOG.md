# Changelog

All notable changes to this project will be documented in this file.

## [1.1.2] - 2026-08-18

### Changed

- Shortened `composer.json`'s (and `nativephp.json`'s) `description` to match the README's own opening line, and brought the two files' descriptions back in sync — the 1.1.1 fix corrected the wording but left them phrased differently from each other. No code changes.

## [1.1.1] - 2026-08-18

### Fixed

- `composer.json`'s own `description` field still described 1.0.0's open-only behaviour after 1.1.0 added `save()`. Packagist reads that field, not `nativephp.json`'s (the plugin-marketplace manifest, updated correctly in 1.1.0) — so the Packagist listing was showing stale wording. No code changes.

## [1.1.0] - 2026-08-18

### Added

- `DocumentPicker::save(string $sourcePath, string $suggestedName, string $mimeType = DocumentPicker::ANY_TYPE)` presents the system "Save As" picker (iOS `UIDocumentPickerViewController(forExporting:)`, Android `ACTION_CREATE_DOCUMENT`) for a file already on disk, and reports the outcome via the new `DocumentSaved` event.
- This is the complement to `pick()`, and closes a real gap the system share sheet alone cannot: `Share::file()` can only offer whatever apps happen to register a share receiver, so a device with none installed has no way to persist the file at all. The Save As picker is backed by the OS's own storage layer (or Android's Storage Access Framework) and always offers somewhere to save, independent of installed apps.
- `DocumentSaved` carries only `?string $name` — the destination's display name on success, `null` on cancel or a failed copy. Deliberately no path: the destination can be a cloud-backed document with no local filesystem path at all, so reporting one would be misleading even when it happens to exist.
- No storage permission required on either platform, same as `pick()` — the returned URI/URL already carries a write grant scoped to that one file.

## [1.0.0] - 2026-08-18

### Added

- `DocumentPicker::pick()` presents the system document picker (iOS `UIDocumentPickerViewController`, Android `ACTION_OPEN_DOCUMENT`) and reports the chosen file via the `DocumentPicked` event.
- The event carries an absolute path to a **copy** of the file inside the app's own storage, so ordinary PHP file reads work on it — iOS via `asCopy: true`, Android by streaming the `content://` URI into `cacheDir`.
- Optional MIME type filter, e.g. `DocumentPicker::pick(['text/csv'])`. iOS maps each MIME type to its uniform type, so one list serves both platforms.
- No storage permission required on either platform — both pickers are system-mediated, and the user choosing a file is the whole grant.
