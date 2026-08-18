<?php

/**
 * Plugin validation tests for DocumentPicker.
 *
 * Run with: ./vendor/bin/pest
 */
beforeEach(function () {
    $this->pluginPath = dirname(__DIR__);
    $this->manifestPath = $this->pluginPath.'/nativephp.json';
});

describe('Plugin Manifest', function () {
    it('has a valid nativephp.json file', function () {
        expect(file_exists($this->manifestPath))->toBeTrue();

        $content = file_get_contents($this->manifestPath);
        json_decode($content, true);

        expect(json_last_error())->toBe(JSON_ERROR_NONE);
    });

    it('has required fields', function () {
        $manifest = json_decode(file_get_contents($this->manifestPath), true);

        expect($manifest)->toHaveKeys(['name', 'namespace', 'bridge_functions']);
        expect($manifest['name'])->toBe('smronju/nativephp-document-picker');
        expect($manifest['namespace'])->toBe('DocumentPicker');
    });

    it('has valid bridge functions', function () {
        $manifest = json_decode(file_get_contents($this->manifestPath), true);

        expect($manifest['bridge_functions'])->toBeArray();

        foreach ($manifest['bridge_functions'] as $function) {
            expect($function)->toHaveKeys(['name']);

            // At least one platform must implement it. (Not toHaveAnyKeys() — that
            // expectation does not exist in Pest 5, which is what runs this suite
            // when the plugin is developed inside the host app.)
            expect(array_intersect(['android', 'ios'], array_keys($function)))->not->toBeEmpty();
        }
    });

    it('declares no permissions, because both pickers are system UI', function () {
        $manifest = json_decode(file_get_contents($this->manifestPath), true);

        // The user choosing a file IS the grant. A storage permission here would be
        // asking for far more than the plugin needs, and stores ask why.
        expect($manifest['android']['permissions'])->toBe([])
            ->and($manifest['ios']['permissions'])->toBe([]);
    });

    it('has valid marketplace metadata', function () {
        $manifest = json_decode(file_get_contents($this->manifestPath), true);

        // Optional but recommended for marketplace
        if (isset($manifest['keywords'])) {
            expect($manifest['keywords'])->toBeArray();
        }

        if (isset($manifest['category'])) {
            expect($manifest['category'])->toBeString();
        }

        if (isset($manifest['platforms'])) {
            expect($manifest['platforms'])->toBeArray();
            foreach ($manifest['platforms'] as $platform) {
                expect($platform)->toBeIn(['android', 'ios']);
            }
        }
    });
});

describe('Native Code', function () {
    it('has Android Kotlin file', function () {
        $kotlinFile = $this->pluginPath.'/resources/android/DocumentPickerFunctions.kt';

        expect(file_exists($kotlinFile))->toBeTrue();

        $content = file_get_contents($kotlinFile);
        expect($content)->toContain('package com.iou.plugins.document_picker');
        expect($content)->toContain('object DocumentPickerFunctions');
        expect($content)->toContain('BridgeFunction');
    });

    it('has iOS Swift file', function () {
        $swiftFile = $this->pluginPath.'/resources/ios/DocumentPickerFunctions.swift';

        expect(file_exists($swiftFile))->toBeTrue();

        $content = file_get_contents($swiftFile);
        expect($content)->toContain('enum DocumentPickerFunctions');
        expect($content)->toContain('BridgeFunction');
    });

    it('has matching bridge function classes in native code', function () {
        $manifest = json_decode(file_get_contents($this->manifestPath), true);

        $kotlinContent = file_get_contents($this->pluginPath.'/resources/android/DocumentPickerFunctions.kt');
        $swiftContent = file_get_contents($this->pluginPath.'/resources/ios/DocumentPickerFunctions.swift');

        foreach ($manifest['bridge_functions'] as $function) {
            // Extract class name from the function reference
            if (isset($function['android'])) {
                $parts = explode('.', $function['android']);
                $className = end($parts);
                expect($kotlinContent)->toContain("class {$className}");
            }

            if (isset($function['ios'])) {
                $parts = explode('.', $function['ios']);
                $className = end($parts);
                expect($swiftContent)->toContain("class {$className}");
            }
        }
    });

    it('hands PHP a real file rather than a content URI or a foreign sandbox path', function () {
        $kotlinContent = file_get_contents($this->pluginPath.'/resources/android/DocumentPickerFunctions.kt');
        $swiftContent = file_get_contents($this->pluginPath.'/resources/ios/DocumentPickerFunctions.swift');

        // The whole point of the plugin: PHP's fopen() cannot read a content:// URI,
        // and iOS needs asCopy to hand back anything outside the provider's sandbox.
        expect($kotlinContent)->toContain('openInputStream')
            ->and($swiftContent)->toContain('asCopy: true');
    });

    it('omits absent payload keys instead of sending explicit nulls', function () {
        $kotlinContent = file_get_contents($this->pluginPath.'/resources/android/DocumentPickerFunctions.kt');
        $swiftContent = file_get_contents($this->pluginPath.'/resources/ios/DocumentPickerFunctions.swift');

        // A present JSON null arrives at a nullable #[On] parameter as '', not null,
        // so a cancel has to send {} — see the DocumentPicked docblock.
        expect($kotlinContent)->toContain('picked?.let')
            ->and($swiftContent)->toContain('if let path = path');
    });

    it('saves through the OS Save As layer instead of the share sheet', function () {
        $kotlinContent = file_get_contents($this->pluginPath.'/resources/android/DocumentPickerFunctions.kt');
        $swiftContent = file_get_contents($this->pluginPath.'/resources/ios/DocumentPickerFunctions.swift');

        // The whole point of save(): it always has somewhere to put the file,
        // independent of which apps happen to be installed with a share receiver.
        expect($kotlinContent)->toContain('ACTION_CREATE_DOCUMENT')
            ->and($swiftContent)->toContain('forExporting:');
    });

    it("does not use Android's typed CreateDocument contract, which fixes the MIME type too early", function () {
        $kotlinContent = file_get_contents($this->pluginPath.'/resources/android/DocumentPickerFunctions.kt');

        // The typed contract fixes its MIME type at registerForActivityResult time,
        // which runs once per coordinator instance, before any call knows what it
        // will be asked to save — hence the raw Intent through the generic
        // StartActivityForResult contract instead.
        expect($kotlinContent)->not->toContain('registerForActivityResult(ActivityResultContracts.CreateDocument')
            ->and($kotlinContent)->toContain('registerForActivityResult(ActivityResultContracts.StartActivityForResult()');
    });

    it('stages a renamed copy for iOS export, since forExporting offers the source file\'s own name', function () {
        $swiftContent = file_get_contents($this->pluginPath.'/resources/ios/DocumentPickerFunctions.swift');

        expect($swiftContent)->toContain('appendingPathComponent(suggestedName)');
    });

    it('dispatches DocumentPicked and DocumentSaved from separate delegate classes', function () {
        $swiftContent = file_get_contents($this->pluginPath.'/resources/ios/DocumentPickerFunctions.swift');

        // Both an opening and an exporting UIDocumentPickerViewController conform to
        // the same delegate protocol; sharing one delegate would make the two outcomes
        // indistinguishable inside its callbacks.
        expect($swiftContent)->toContain('final class DocumentExportDelegate')
            ->and($swiftContent)->toContain('DocumentSaved')
            ->and(substr_count($swiftContent, 'DocumentPickerDelegate'))->toBeGreaterThan(0);
    });
});

describe('PHP Classes', function () {
    it('has service provider', function () {
        $file = $this->pluginPath.'/src/DocumentPickerServiceProvider.php';
        expect(file_exists($file))->toBeTrue();

        $content = file_get_contents($file);
        expect($content)->toContain('namespace Smronju\NativephpDocumentPicker');
        expect($content)->toContain('class DocumentPickerServiceProvider');
    });

    it('has facade', function () {
        $file = $this->pluginPath.'/src/Facades/DocumentPicker.php';
        expect(file_exists($file))->toBeTrue();

        $content = file_get_contents($file);
        expect($content)->toContain('namespace Smronju\NativephpDocumentPicker\Facades');
        expect($content)->toContain('class DocumentPicker extends Facade');
    });

    it('has main implementation class', function () {
        $file = $this->pluginPath.'/src/DocumentPicker.php';
        expect(file_exists($file))->toBeTrue();

        $content = file_get_contents($file);
        expect($content)->toContain('namespace Smronju\NativephpDocumentPicker');
        expect($content)->toContain('class DocumentPicker');
    });

    it('parses, despite a MIME glob that would close a docblock', function () {
        // '*/*' written inside a PHPDoc comment ends the block early and breaks the
        // file — hence DocumentPicker::ANY_TYPE. This asserts the whole plugin still
        // parses, which is the only symptom that mistake has.
        foreach (['src/DocumentPicker.php', 'src/Facades/DocumentPicker.php', 'src/Events/DocumentPicked.php', 'src/Events/DocumentSaved.php'] as $file) {
            $path = $this->pluginPath.'/'.$file;

            expect(exec(sprintf('php -l %s 2>&1', escapeshellarg($path))))
                ->toContain('No syntax errors');
        }
    });

    it('has an event whose every property defaults to null', function () {
        $file = $this->pluginPath.'/src/Events/DocumentPicked.php';
        expect(file_exists($file))->toBeTrue();

        $content = file_get_contents($file);

        // Without the defaults a cancel throws ArgumentCountError, on device only.
        expect($content)->toContain('public ?string $path = null')
            ->and($content)->toContain('public ?string $name = null');
    });

    it('has a DocumentSaved event with no path, only a nullable name', function () {
        $file = $this->pluginPath.'/src/Events/DocumentSaved.php';
        expect(file_exists($file))->toBeTrue();

        $content = file_get_contents($file);

        expect($content)->toContain('public ?string $name = null')
            // No path property: the destination can be a cloud-backed document with
            // no local filesystem path at all, so this event never claims one.
            ->and($content)->not->toContain('$path');
    });
});

describe('Composer Configuration', function () {
    it('has valid composer.json', function () {
        $composerPath = $this->pluginPath.'/composer.json';
        expect(file_exists($composerPath))->toBeTrue();

        $content = file_get_contents($composerPath);
        $composer = json_decode($content, true);

        expect(json_last_error())->toBe(JSON_ERROR_NONE);
        expect($composer['type'])->toBe('nativephp-plugin');
        expect($composer['extra']['nativephp']['manifest'])->toBe('nativephp.json');
    });
});

describe('Assets', function () {
    it('has valid assets configuration', function () {
        $manifest = json_decode(file_get_contents($this->manifestPath), true);

        // Assets are at top level with android/ios nested inside
        if (isset($manifest['assets'])) {
            expect($manifest['assets'])->toBeArray();

            if (isset($manifest['assets']['android'])) {
                expect($manifest['assets']['android'])->toBeArray();
            }

            if (isset($manifest['assets']['ios'])) {
                expect($manifest['assets']['ios'])->toBeArray();
            }
        }
    });
});
