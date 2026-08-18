# NativePHP Document Picker

Presents the system document picker in a [NativePHP Mobile](https://nativephp.com/mobile)
app and hands PHP an absolute path to a **copy** of the chosen file.

- iOS — `UIDocumentPickerViewController(forOpeningContentTypes:asCopy:)`
- Android — `ACTION_OPEN_DOCUMENT`, streamed into the app's cache

No storage permission on either platform: both pickers are system UI, and the user
choosing a file is the entire grant.

## Why a copy

Neither platform hands back something PHP can read. Android returns a `content://` URI
belonging to another app's provider, which `fopen()` cannot open at all; iOS returns a
URL inside the provider's sandbox that needs coordinated access and a security-scoped
resource dance the embedded runtime can't perform. So the plugin copies first and
reports the copy's path — that is the whole job.

## Installation

```bash
composer require smronju/nativephp-document-picker
php artisan vendor:publish --tag=nativephp-plugins-provider
php artisan native:plugin:register smronju/nativephp-document-picker
php artisan native:plugin:list   # DocumentPicker.Pick should appear
```

Then rebuild — native code only compiles in at build time:

```bash
php artisan native:run android   # or ios
```

## Usage

```php
use Smronju\NativephpDocumentPicker\Facades\DocumentPicker;

DocumentPicker::pick();                            // anything
DocumentPicker::pick(['text/csv', 'text/plain']);  // narrowed
```

`pick()` only presents the picker. The result arrives via an event, because choosing a
file can take arbitrarily long — a file in a cloud provider is downloaded first.

```php
use Native\Mobile\Attributes\On;
use Smronju\NativephpDocumentPicker\Events\DocumentPicked;

#[On(DocumentPicked::class)]
public function handleDocumentPicked(?string $path = null, ?string $name = null): void
{
    if ($path === null) {
        return; // cancelled, or the copy failed
    }

    $contents = file_get_contents($path);
}
```

Each parameter needs its own `= null` default even though the types are nullable — the
`#[On]` dispatcher supplies an argument only for payload keys that are present, and this
plugin omits both on cancel. (An explicit JSON null would arrive as `''`, not `null`.)

## Notes

- **The copy is temporary.** Read it, or move it somewhere durable, inside the listener.
  Android keeps only the most recently picked file; iOS may clear its temporary directory
  at any time.
- **`$name` is untrusted** — it comes from another app's provider. The Android side
  strips path separators before using it as a filename; do the same before putting it
  into a path of your own.
- **MIME types are the shared vocabulary.** iOS maps each to a `UTType`; anything it
  doesn't recognise is dropped rather than guessed at, and an empty list falls back to
  every file.

## License

MIT
