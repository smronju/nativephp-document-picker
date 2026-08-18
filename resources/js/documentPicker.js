/**
 * DocumentPicker Plugin for NativePHP Mobile
 *
 * Not used by IOU itself (it's a native-UI-only app, no web view), but kept so the
 * plugin works from a web-view context too, per NativePHP plugin conventions.
 *
 * @example
 * import { documentPicker } from '@smronju/nativephp-document-picker';
 *
 * await documentPicker.pick(['text/csv']);
 * // listen for the "Smronju\NativephpDocumentPicker\Events\DocumentPicked" native event for the result
 */

const baseUrl = '/_native/api/call';

/**
 * Internal bridge call function
 * @private
 */
async function bridgeCall(method, params = {}) {
    const response = await fetch(baseUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
        },
        body: JSON.stringify({ method, params })
    });

    const result = await response.json();

    if (result.status === 'error') {
        throw new Error(result.message || 'Native call failed');
    }

    const nativeResponse = result.data;
    if (nativeResponse && nativeResponse.data !== undefined) {
        return nativeResponse.data;
    }

    return nativeResponse;
}

/**
 * Present the system document picker. Fire-and-forget — the chosen file's path
 * arrives via the DocumentPicked native event, not this call's return value.
 *
 * @param {string[]} mimeTypes What the picker will let the user choose.
 * @returns {Promise<any>}
 */
export async function pick(mimeTypes = ['*/*']) {
    return bridgeCall('DocumentPicker.Pick', { mime_types: mimeTypes });
}

/**
 * DocumentPicker namespace object
 */
export const documentPicker = {
    pick
};

export default documentPicker;
