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

    /**
     * Present the system "Save As" picker for a file already on disk.
     *
     * The complement to {@see self::pick()}: where that hands a foreign file INTO the
     * app, this hands one OUT, to a location the user chooses — Downloads, an SD card,
     * a cloud provider's own app — independent of the system share sheet, which can
     * only offer whatever apps happen to register a receiver. On a device with no such
     * app, the share sheet has nothing to save to; this dialog always does, because it
     * is backed by the OS's own storage layer rather than another app's willingness to
     * accept a share.
     *
     * Fire-and-forget, like {@see self::pick()}: the outcome arrives via the
     * {@see Events\DocumentSaved} event. There is no path in that event to read
     * afterwards — the destination can be a cloud-backed document with no local
     * filesystem path at all, so nothing would be readable from it even if one were
     * reported. `$sourcePath` must already exist; this does not create it.
     *
     * @param  string  $sourcePath  an absolute path to the file to save, already written
     * @param  string  $suggestedName  the filename offered in the Save panel — on iOS
     *                                 this is what the exported file is renamed to first,
     *                                 since `UIDocumentPickerViewController(forExporting:)`
     *                                 otherwise offers the source file's own name
     * @param  string  $mimeType  what kind of file this is, e.g. "text/csv". Defaults to
     *                            {@see self::ANY_TYPE}.
     */
    public function save(string $sourcePath, string $suggestedName, string $mimeType = self::ANY_TYPE): void
    {
        if (function_exists('nativephp_call')) {
            nativephp_call('DocumentPicker.Save', json_encode([
                'source_path' => $sourcePath,
                'suggested_name' => $suggestedName,
                'mime_type' => $mimeType,
            ]));
        }
    }
}
