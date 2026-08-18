<?php

namespace Smronju\NativephpDocumentPicker;

class DocumentPicker
{
    /**
     * The MIME type meaning "any file".
     *
     * A constant rather than an inline literal because the glob closes a PHPDoc
     * comment: written out in a docblock, its slash-star ends the block early and the
     * file stops parsing. Referring to the constant keeps it out of every docblock
     * that has to name the default.
     */
    public const string ANY_TYPE = '*/*';

    /**
     * Present the system document picker.
     *
     * Fire-and-forget: the chosen file's path (or null if the user cancelled) arrives
     * asynchronously via the {@see Events\DocumentPicked} event, not as this call's
     * return value — browsing for a file can take arbitrarily long, and the file may
     * have to be downloaded from a cloud provider first.
     *
     * The path the event carries is always a *copy* inside this app's own storage, so
     * ordinary PHP file reads work on it. No storage permission is involved: both
     * pickers are system UI, and the user choosing one file is the whole grant.
     *
     * @param  list<string>  $mimeTypes  what the picker lets the user choose, as MIME
     *                                   types (iOS maps each to its uniform type).
     *                                   Defaults to {@see self::ANY_TYPE}.
     */
    public function pick(array $mimeTypes = [self::ANY_TYPE]): void
    {
        if (function_exists('nativephp_call')) {
            nativephp_call('DocumentPicker.Pick', json_encode([
                'mime_types' => array_values($mimeTypes),
            ]));
        }
    }
}
