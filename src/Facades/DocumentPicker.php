<?php

namespace Smronju\NativephpDocumentPicker\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static void pick(array $mimeTypes = [\Smronju\NativephpDocumentPicker\DocumentPicker::ANY_TYPE])
 * @method static void save(string $sourcePath, string $suggestedName, string $mimeType = \Smronju\NativephpDocumentPicker\DocumentPicker::ANY_TYPE)
 *
 * @see \Smronju\NativephpDocumentPicker\DocumentPicker
 */
class DocumentPicker extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Smronju\NativephpDocumentPicker\DocumentPicker::class;
    }
}
