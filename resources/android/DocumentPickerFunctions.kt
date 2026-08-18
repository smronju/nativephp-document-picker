package com.iou.plugins.document_picker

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
