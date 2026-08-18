## smronju/nativephp-document-picker

Presents the system document picker (iOS `UIDocumentPickerViewController`, Android
`ACTION_OPEN_DOCUMENT`) to open a foreign file, and the system "Save As" picker to
save one back out to a location the user chooses. No storage permission is required
either way — both pickers are system-mediated, and the user choosing a
file/destination is the whole grant.

### Installation

```bash
composer require smronju/nativephp-document-picker
php artisan vendor:publish --tag=nativephp-plugins-provider
php artisan native:plugin:register smronju/nativephp-document-picker
```

### PHP Usage

Use the `DocumentPicker` facade:

@verbatim
<code-snippet name="Presenting the document picker" lang="php">
use Smronju\NativephpDocumentPicker\Facades\DocumentPicker;

// Anything the device can open
DocumentPicker::pick();

// Narrowed to one or more MIME types
DocumentPicker::pick(['text/csv', 'text/plain']);
</code-snippet>
@endverbatim

`pick()` is fire-and-forget: it only presents the picker. The result arrives
asynchronously via the `DocumentPicked` event once the user finishes — which can be a
while, since a file stored in a cloud provider is downloaded first.

### Available Methods

- `DocumentPicker::pick(array $mimeTypes = [DocumentPicker::ANY_TYPE])`: Present the
  system document picker. iOS maps each MIME type to its uniform type, so one list
  serves both platforms; unrecognised types are dropped rather than guessed at.
- `DocumentPicker::save(string $sourcePath, string $suggestedName, string $mimeType = DocumentPicker::ANY_TYPE)`:
  Present the system "Save As" picker for a file already on disk. The complement to
  `pick()` — this hands a file OUT to wherever the user chooses (Downloads, an SD
  card, a cloud provider's own app), independent of the system share sheet, which can
  only offer whatever apps happen to register a share receiver.

### Events

- `DocumentPicked`: Listen with `#[On(DocumentPicked::class)]`. Carries `?string $path`
  and `?string $name` — both `null` when the user cancels, and also when the file could
  not be copied, since from PHP's side those are the same outcome.
- `DocumentSaved`: Listen with `#[On(DocumentSaved::class)]`. Carries only
  `?string $name` — the destination's display name on success, `null` on cancel or a
  failed copy. No path is reported: the destination can be a cloud-backed document
  with no local filesystem path at all.

@verbatim
<code-snippet name="Reading the picked file" lang="php">
use Native\Mobile\Attributes\On;
use Smronju\NativephpDocumentPicker\Events\DocumentPicked;

#[On(DocumentPicked::class)]
public function handleDocumentPicked(?string $path = null, ?string $name = null): void
{
    if ($path === null) {
        return;
    }

    $contents = file_get_contents($path);
}
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Saving a file the app already wrote" lang="php">
use Native\Mobile\Attributes\On;
use Smronju\NativephpDocumentPicker\Facades\DocumentPicker;
use Smronju\NativephpDocumentPicker\Events\DocumentSaved;

DocumentPicker::save($absolutePathToCsv, 'report.csv', 'text/csv');

#[On(DocumentSaved::class)]
public function handleDocumentSaved(?string $name = null): void
{
    if ($name === null) {
        return; // cancelled, or the copy failed
    }

    // $name is the destination's display name — there is nothing further to read.
}
</code-snippet>
@endverbatim

Each listener parameter needs its own `= null` default, even though the types are
already nullable: the native event dispatcher only supplies an argument for payload
keys actually present, and this plugin omits every key entirely on cancel (an explicit
null would arrive as `''`, not `null` — the dispatcher casts any *present* value to the
parameter's declared type).

### Notes

- **`pick()`'s path is a copy.** iOS is passed `asCopy: true`; Android streams the
  `content://` URI into `cacheDir`. PHP's `fopen()` cannot read either platform's
  original, which is the reason the plugin exists rather than just returning the URI.
- **The copy is temporary.** Read it (or move it somewhere durable) in the listener.
  Android keeps only the most recently picked file; iOS may clear its temporary
  directory whenever it likes.
- **`$name` is untrusted** on `DocumentPicked` — it comes from another app's content
  provider. The Android side strips path separators before using it as a filename; do
  the same before echoing it into a path of your own.
- **`save()`'s `$sourcePath` must already exist** — this presents a picker for a file
  the app already wrote; it does not create one. iOS renames a staged copy to
  `$suggestedName` first, since `forExporting` otherwise offers the source file's own
  name in the Save panel; Android passes the name through `Intent.EXTRA_TITLE`
  directly, which the destination provider may still adjust.
