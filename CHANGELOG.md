# Changelog

All notable changes to this project will be documented in this file.

## [1.0.0] - 2026-08-18

### Added

- `DocumentPicker::pick()` presents the system document picker (iOS `UIDocumentPickerViewController`, Android `ACTION_OPEN_DOCUMENT`) and reports the chosen file via the `DocumentPicked` event.
- The event carries an absolute path to a **copy** of the file inside the app's own storage, so ordinary PHP file reads work on it — iOS via `asCopy: true`, Android by streaming the `content://` URI into `cacheDir`.
- Optional MIME type filter, e.g. `DocumentPicker::pick(['text/csv'])`. iOS maps each MIME type to its uniform type, so one list serves both platforms.
- No storage permission required on either platform — both pickers are system-mediated, and the user choosing a file is the whole grant.
