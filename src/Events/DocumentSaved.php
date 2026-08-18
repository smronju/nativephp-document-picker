<?php

namespace Smronju\NativephpDocumentPicker\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched after the "Save As" picker closes.
 *
 * `$name` is the destination file's display name when the save succeeded, and `null`
 * both when the user cancelled and when the copy itself failed — from the caller's
 * side those are the same outcome: nothing was saved. There is deliberately no path
 * here, unlike {@see DocumentPicked}: the destination can be a cloud-backed document
 * with no local filesystem path at all, so reporting one would be misleading even when
 * it happens to exist.
 *
 * `$name` needs its own `= null` default even though it is already nullable: the
 * `#[On]` dispatcher binds by name and falls back to the parameter's default when a key
 * is absent, with no `allowsNull()` branch, so a cancel would otherwise throw
 * ArgumentCountError.
 */
class DocumentSaved
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ?string $name = null,
    ) {}
}
