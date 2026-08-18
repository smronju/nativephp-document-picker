import Foundation
import UIKit
import UniformTypeIdentifiers

// MARK: - DocumentPicker Function Namespace

/// Namespace: "DocumentPicker.*"
enum DocumentPickerFunctions {

    // MARK: - DocumentPicker.Pick

    /// Present the system document picker.
    ///
    /// `UIDocumentPickerViewController` is system UI: the user choosing a file IS the
    /// permission grant, so this plugin declares no entitlement and no usage
    /// description — there is nothing to ask for.
    ///
    /// Returns immediately once the picker is on screen; the chosen file (or nil on
    /// cancel) arrives later via the DocumentPicked event.
    class Pick: BridgeFunction {
        func execute(parameters: [String: Any]) throws -> [String: Any] {
            let mimeTypes = (parameters["mime_types"] as? [String]) ?? []
            let contentTypes = DocumentPickerDelegate.contentTypes(for: mimeTypes)

            var success = false
            let semaphore = DispatchSemaphore(value: 0)

            DispatchQueue.main.async {
                guard let windowScene = UIApplication.shared.connectedScenes.first as? UIWindowScene,
                      let rootViewController = windowScene.windows.first?.rootViewController else {
                    semaphore.signal()
                    return
                }

                var topVC = rootViewController
                while let presented = topVC.presentedViewController {
                    topVC = presented
                }

                // asCopy: true is what makes the result readable from PHP. Without it
                // the URL points into the provider's own sandbox and needs
                // coordinated access plus a security-scoped resource dance that the
                // embedded runtime cannot perform; with it, iOS hands back a plain
                // file in this app's temporary directory.
                let picker = UIDocumentPickerViewController(forOpeningContentTypes: contentTypes, asCopy: true)
                picker.delegate = DocumentPickerDelegate.shared
                picker.allowsMultipleSelection = false

                topVC.present(picker, animated: true) {
                    success = true
                    semaphore.signal()
                }
            }

            _ = semaphore.wait(timeout: .now() + 2)

            return BridgeResponse.success(data: ["success": success])
        }
    }

    // MARK: - DocumentPicker.Save

    /// Present the system "Save As" picker for a file already on disk.
    ///
    /// `UIDocumentPickerViewController(forExporting:)` is the complement of the
    /// opening picker used by `Pick`, and is itself system UI needing no entitlement.
    /// The OS performs the copy to wherever the user chooses — this function never
    /// touches the destination directly.
    class Save: BridgeFunction {
        func execute(parameters: [String: Any]) throws -> [String: Any] {
            let sourcePath = parameters["source_path"] as? String ?? ""
            let suggestedName = parameters["suggested_name"] as? String ?? "file"

            guard FileManager.default.fileExists(atPath: sourcePath) else {
                return BridgeResponse.success(data: ["success": false])
            }

            // forExporting shows the given URL's OWN filename in the Save panel — there
            // is no separate "suggested name" parameter, unlike Android's EXTRA_TITLE.
            // Staging a copy under `suggestedName` first is what makes the two
            // platforms agree on what the panel offers.
            let stagingDirectory = FileManager.default.temporaryDirectory
                .appendingPathComponent("document-picker-export", isDirectory: true)
            let stagedURL = stagingDirectory.appendingPathComponent(suggestedName)

            do {
                try FileManager.default.createDirectory(at: stagingDirectory, withIntermediateDirectories: true)
                try? FileManager.default.removeItem(at: stagedURL)
                try FileManager.default.copyItem(atPath: sourcePath, toPath: stagedURL.path)
            } catch {
                return BridgeResponse.success(data: ["success": false])
            }

            var success = false
            let semaphore = DispatchSemaphore(value: 0)

            DispatchQueue.main.async {
                guard let windowScene = UIApplication.shared.connectedScenes.first as? UIWindowScene,
                      let rootViewController = windowScene.windows.first?.rootViewController else {
                    semaphore.signal()
                    return
                }

                var topVC = rootViewController
                while let presented = topVC.presentedViewController {
                    topVC = presented
                }

                // asCopy: true here means the OS copies the STAGED file to the chosen
                // destination and leaves the original in place — not that this call
                // reads the destination back, which nothing does.
                let picker = UIDocumentPickerViewController(forExporting: [stagedURL], asCopy: true)
                picker.delegate = DocumentExportDelegate.shared

                topVC.present(picker, animated: true) {
                    success = true
                    semaphore.signal()
                }
            }

            _ = semaphore.wait(timeout: .now() + 2)

            return BridgeResponse.success(data: ["success": success])
        }
    }
}

// MARK: - Document Picker Delegate

/// Retains the picker's delegate for the life of the app.
///
/// `UIDocumentPickerViewController.delegate` is a weak reference — a delegate scoped
/// to the `Pick` function call would be deallocated the instant `execute()` returns,
/// long before the user has chosen anything.
final class DocumentPickerDelegate: NSObject, UIDocumentPickerDelegate {
    static let shared = DocumentPickerDelegate()

    private override init() {
        super.init()
    }

    /// Maps the PHP-side MIME types onto uniform types.
    ///
    /// `UTType(mimeType:)` is the bridge between the two vocabularies, so one PHP API
    /// serves both platforms. Anything unrecognised is dropped rather than guessed at,
    /// and an empty result falls back to `.item` — every file — because a picker that
    /// can open nothing looks broken rather than restrictive.
    static func contentTypes(for mimeTypes: [String]) -> [UTType] {
        let types = mimeTypes.compactMap { mimeType -> UTType? in
            if mimeType == "*/*" {
                return .item
            }

            return UTType(mimeType: mimeType)
        }

        return types.isEmpty ? [.item] : types
    }

    func documentPicker(_ controller: UIDocumentPickerViewController, didPickDocumentsAt urls: [URL]) {
        guard let url = urls.first else {
            dispatch(path: nil, name: nil)
            return
        }

        dispatch(path: url.path, name: url.lastPathComponent)
    }

    func documentPickerWasCancelled(_ controller: UIDocumentPickerViewController) {
        dispatch(path: nil, name: nil)
    }

    private func dispatch(path: String?, name: String?) {
        // Omit the keys entirely rather than sending explicit nulls: the PHP-side
        // #[On] dispatcher casts any *present* payload value to the listener
        // parameter's declared type, and `(string) null` in PHP is `''`, not `null` —
        // an absent key is what makes the nullable parameter's own default apply.
        var payload: [String: Any] = [:]
        if let path = path {
            payload["path"] = path
        }
        if let name = name {
            payload["name"] = name
        }

        DispatchQueue.main.async {
            LaravelBridge.shared.send?(
                "Smronju\\NativephpDocumentPicker\\Events\\DocumentPicked",
                payload
            )
        }
    }
}

// MARK: - Document Export Delegate

/// Retains the export picker's delegate for the life of the app, for the same reason
/// as `DocumentPickerDelegate` — a call-scoped delegate would be deallocated before
/// the user finishes choosing a destination.
///
/// A separate class from `DocumentPickerDelegate` rather than a shared one: both an
/// opening picker and an exporting picker conform to the same
/// `UIDocumentPickerDelegate` protocol and would otherwise be indistinguishable inside
/// one delegate's callbacks, but the two need to dispatch different events —
/// `DocumentPicked` for a file coming in, `DocumentSaved` for one going out.
final class DocumentExportDelegate: NSObject, UIDocumentPickerDelegate {
    static let shared = DocumentExportDelegate()

    private override init() {
        super.init()
    }

    func documentPicker(_ controller: UIDocumentPickerViewController, didPickDocumentsAt urls: [URL]) {
        dispatch(name: urls.first?.lastPathComponent)
    }

    func documentPickerWasCancelled(_ controller: UIDocumentPickerViewController) {
        dispatch(name: nil)
    }

    private func dispatch(name: String?) {
        // Key omitted rather than sent as an explicit null — see the identical note on
        // DocumentPickerDelegate.dispatch(path:name:) above.
        var payload: [String: Any] = [:]
        if let name = name {
            payload["name"] = name
        }

        DispatchQueue.main.async {
            LaravelBridge.shared.send?(
                "Smronju\\NativephpDocumentPicker\\Events\\DocumentSaved",
                payload
            )
        }
    }
}
