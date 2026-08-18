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
