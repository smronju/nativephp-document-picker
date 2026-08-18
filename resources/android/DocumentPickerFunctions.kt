package com.iou.plugins.document_picker

import android.content.Intent
import android.net.Uri
import android.provider.OpenableColumns
import androidx.activity.result.contract.ActivityResultContracts
import androidx.fragment.app.Fragment
import androidx.fragment.app.FragmentActivity
import com.nativephp.mobile.bridge.BridgeFunction
import com.nativephp.mobile.utils.NativeActionCoordinator
import org.json.JSONObject
import java.io.File

/**
 * Namespace: "DocumentPicker.*"
 */
object DocumentPickerFunctions {

    /**
     * Present the system document picker.
     *
     * `ACTION_OPEN_DOCUMENT` grants read access scoped to the single URI it returns,
     * so — unlike walking external storage — this needs no READ_EXTERNAL_STORAGE or
     * MANAGE_EXTERNAL_STORAGE permission, and this plugin declares none.
     *
     * Returns immediately once the picker is launched; the chosen file (or null on
     * cancel) arrives later via the DocumentPicked event.
     */
    class Pick(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val mimeTypes = (parameters["mime_types"] as? List<*>)
                ?.filterIsInstance<String>()
                ?.takeIf { it.isNotEmpty() }
                ?: listOf("*/*")

            // Bridge functions run off the main thread, but FragmentManager
            // transactions and ActivityResultLauncher.launch() both assert they're on
            // the fragment host's main thread and throw otherwise — the same trap the
            // contacts picker hit with "Must be called from main thread of fragment
            // host".
            activity.runOnUiThread {
                DocumentPickerCoordinator.install(activity).pick(mimeTypes.toTypedArray())
            }

            return mapOf("success" to true)
        }
    }

    /**
     * Present the system "Save As" picker for a file already on disk.
     *
     * `ACTION_CREATE_DOCUMENT` is the complement of `ACTION_OPEN_DOCUMENT`: the OS lets
     * the user choose ANY destination the Storage Access Framework exposes — internal
     * storage, an SD card, Drive, Dropbox — independent of what apps happen to be
     * installed with a share receiver, which is the actual gap this closes over the
     * `Share.File` bridge function alone. No WRITE_EXTERNAL_STORAGE permission is
     * needed: the returned URI already carries a write grant scoped to that one file.
     *
     * Built as a raw `Intent` through the generic `StartActivityForResult` contract
     * rather than the typed `ActivityResultContracts.CreateDocument(mimeType)`: that
     * contract fixes its MIME type at `registerForActivityResult` time, which runs
     * once per coordinator instance, before any call knows what it will be asked to
     * save.
     *
     * Returns immediately once the picker is launched; the outcome (or null on cancel)
     * arrives later via the DocumentSaved event.
     */
    class Save(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val sourcePath = parameters["source_path"] as? String
            val suggestedName = (parameters["suggested_name"] as? String)?.takeIf { it.isNotBlank() } ?: "file"
            val mimeType = (parameters["mime_type"] as? String)?.takeIf { it.isNotBlank() } ?: "*/*"

            if (sourcePath.isNullOrEmpty() || !File(sourcePath).exists()) {
                return mapOf("success" to false)
            }

            activity.runOnUiThread {
                DocumentExportCoordinator.install(activity).save(sourcePath, suggestedName, mimeType)
            }

            return mapOf("success" to true)
        }
    }
}

/**
 * Headless Fragment hosting the document-picker launcher.
 *
 * `registerForActivityResult` must run before its owner reaches STARTED, which rules
 * out registering inside [DocumentPickerFunctions.Pick.execute] — that runs long after
 * the app has started. A dedicated Fragment registering the launcher in its own
 * initializer sidesteps that, the same way NativePHP's core `NativeActionCoordinator`
 * hosts its own file picker.
 */
class DocumentPickerCoordinator : Fragment() {

    private val picker =
        registerForActivityResult(ActivityResultContracts.OpenDocument()) { uri ->
            dispatch(uri?.let { copyIntoCache(it) })
        }

    fun pick(mimeTypes: Array<String>) {
        picker.launch(mimeTypes)
    }

    /**
     * Streams the picked document into the app's own cache and returns its real path
     * and original name.
     *
     * The picker returns a `content://` URI backed by another app's provider, which
     * PHP's `fopen()` cannot open — the copy is what turns the grant into something
     * the embedded runtime can read. Returns null when the copy fails, which the event
     * reports the same way as a cancel: there is nothing to read either way.
     */
    private fun copyIntoCache(uri: Uri): Pair<String, String>? {
        val context = requireContext()
        val name = displayNameFor(uri) ?: "document"

        val directory = File(context.cacheDir, "picked-documents").apply {
            mkdirs()
            // One picked file at a time. Nothing else prunes this directory, and a
            // ledger CSV picked on every restore would otherwise accumulate.
            listFiles()?.forEach { it.delete() }
        }

        return runCatching {
            val destination = File(directory, name)

            context.contentResolver.openInputStream(uri)?.use { input ->
                destination.outputStream().use { output -> input.copyTo(output) }
            } ?: return null

            destination.absolutePath to name
        }.getOrNull()
    }

    /**
     * The file's display name, with anything path-like stripped out.
     *
     * DISPLAY_NAME comes from another app's provider, so it is untrusted input: a name
     * containing a separator would otherwise let the copy land outside the cache
     * directory it is meant to stay in.
     */
    private fun displayNameFor(uri: Uri): String? =
        requireContext().contentResolver
            .query(uri, arrayOf(OpenableColumns.DISPLAY_NAME), null, null, null)
            ?.use { cursor -> if (cursor.moveToFirst()) cursor.getString(0) else null }
            ?.replace(Regex("[/\\\\]"), "_")
            ?.trim()
            ?.takeIf { it.isNotEmpty() }

    private fun dispatch(picked: Pair<String, String>?) {
        // Keys omitted rather than sent as JSON null: the PHP-side #[On] dispatcher
        // casts any present payload value to the listener parameter's declared type,
        // and `(string) null` in PHP is `''`, not `null` — an absent key is what makes
        // the nullable parameter's own default apply.
        val payload = JSONObject().apply {
            picked?.let { (path, name) ->
                put("path", path)
                put("name", name)
            }
        }

        NativeActionCoordinator.dispatchEvent(
            requireActivity() as FragmentActivity,
            "Smronju\\NativephpDocumentPicker\\Events\\DocumentPicked",
            payload.toString()
        )
    }

    companion object {
        private const val TAG = "DocumentPickerCoordinator"

        fun install(activity: FragmentActivity): DocumentPickerCoordinator =
            activity.supportFragmentManager.findFragmentByTag(TAG) as? DocumentPickerCoordinator
                ?: DocumentPickerCoordinator().also {
                    activity.supportFragmentManager.beginTransaction()
                        .add(it, TAG)
                        .commitNowAllowingStateLoss()
                }
    }
}

/**
 * Headless Fragment hosting the "Save As" launcher.
 *
 * A separate Fragment from [DocumentPickerCoordinator] rather than a shared one: each
 * `registerForActivityResult` call is a distinct launcher slot tied to one contract, and
 * `ACTION_CREATE_DOCUMENT` here is launched as a raw `Intent` through the generic
 * `StartActivityForResult` contract — a different shape from `Pick`'s typed
 * `OpenDocument()` contract — so keeping the two launchers on separate Fragments avoids
 * one coordinator juggling two unrelated result types.
 */
class DocumentExportCoordinator : Fragment() {

    /** The file being saved, held only between [save] and the launcher's callback. */
    private var pendingSourcePath: String? = null

    private val creator =
        registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
            val uri = result.data?.data
            dispatch(uri?.let { copySourceInto(it) })
        }

    fun save(sourcePath: String, suggestedName: String, mimeType: String) {
        pendingSourcePath = sourcePath

        val intent = Intent(Intent.ACTION_CREATE_DOCUMENT).apply {
            addCategory(Intent.CATEGORY_OPENABLE)
            type = mimeType
            putExtra(Intent.EXTRA_TITLE, suggestedName)
        }

        creator.launch(intent)
    }

    /**
     * Streams the pending source file into wherever the user chose.
     *
     * `ACTION_CREATE_DOCUMENT` hands back a URI ready to write into — not a filesystem
     * path, since the destination can be a cloud-backed document with no local path at
     * all. `openOutputStream` is the one write path that works regardless of what kind
     * of destination it turns out to be.
     */
    private fun copySourceInto(uri: Uri): String? {
        val sourcePath = pendingSourcePath ?: return null
        val sourceFile = File(sourcePath)

        if (!sourceFile.exists()) {
            return null
        }

        return runCatching {
            requireContext().contentResolver.openOutputStream(uri)?.use { output ->
                sourceFile.inputStream().use { input -> input.copyTo(output) }
            } ?: return null

            displayNameFor(uri) ?: sourceFile.name
        }.getOrNull()
    }

    private fun displayNameFor(uri: Uri): String? =
        requireContext().contentResolver
            .query(uri, arrayOf(OpenableColumns.DISPLAY_NAME), null, null, null)
            ?.use { cursor -> if (cursor.moveToFirst()) cursor.getString(0) else null }

    private fun dispatch(name: String?) {
        // Key omitted rather than sent as JSON null — see the identical note on
        // DocumentPickerCoordinator.dispatch(picked:) above.
        val payload = JSONObject().apply {
            name?.let { put("name", it) }
        }

        NativeActionCoordinator.dispatchEvent(
            requireActivity() as FragmentActivity,
            "Smronju\\NativephpDocumentPicker\\Events\\DocumentSaved",
            payload.toString()
        )
    }

    companion object {
        private const val TAG = "DocumentExportCoordinator"

        fun install(activity: FragmentActivity): DocumentExportCoordinator =
            activity.supportFragmentManager.findFragmentByTag(TAG) as? DocumentExportCoordinator
                ?: DocumentExportCoordinator().also {
                    activity.supportFragmentManager.beginTransaction()
                        .add(it, TAG)
                        .commitNowAllowingStateLoss()
                }
    }
}
