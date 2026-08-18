<?php

namespace Smronju\NativephpDocumentPicker\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched after the system document picker closes.
 *
 * `$path` is an absolute path to a copy of the chosen file inside the app's own
 * storage — never a `content://` URI or a path into another app's sandbox, neither of
 * which PHP can read. `$name` is the file's original display name, which the copy's
 * own name does not always preserve.
 *
 * Both are null when the user cancelled rather than chose a file, and also when the
 * file could not be copied (an unreadable cloud file, or no room for the copy) — from
 * PHP's side those are the same outcome: nothing to read.
 *
 * Both parameters need their own `= null` default even though they are already
 * nullable: the `#[On]` dispatcher binds by name and falls back to the parameter's
 * default when a key is absent, with no `allowsNull()` branch, so a cancel would
 * otherwise throw ArgumentCountError.
 */
class DocumentPicked
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ?string $path = null,
        public ?string $name = null,
    ) {}
}
