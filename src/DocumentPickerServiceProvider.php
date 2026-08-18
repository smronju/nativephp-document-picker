<?php

namespace Smronju\NativephpDocumentPicker;

use Illuminate\Support\ServiceProvider;

class DocumentPickerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DocumentPicker::class, function () {
            return new DocumentPicker;
        });
    }
}
