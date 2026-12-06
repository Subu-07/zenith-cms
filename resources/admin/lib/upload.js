// File uploads for the media library and the media picker. XMLHttpRequest
// rather than fetch, because only it reports upload progress.
//   201 { media }              -> the stored file
//   422 { message, errors }    -> errors.file says why it was refused
//   409 + X-Zira-Location      -> the session expired: leave the app

export function uploadFile(file, { csrf, onProgress } = {}) {
    return new Promise((resolve) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', '/admin/media');
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-CSRF-Token', csrf ?? '');
        xhr.setRequestHeader('X-Zira-Impulse', 'true');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

        xhr.upload.addEventListener('progress', (event) => {
            if (event.lengthComputable) onProgress?.(event.loaded / event.total);
        });
        xhr.addEventListener('load', () => {
            if (xhr.status === 409 && xhr.getResponseHeader('X-Zira-Location')) {
                window.location.assign(xhr.getResponseHeader('X-Zira-Location'));
                return;
            }
            let body = {};
            try { body = JSON.parse(xhr.responseText); } catch { /* not JSON */ }
            if (xhr.status === 201 && body.media) {
                resolve({ media: body.media });
                return;
            }
            resolve({
                error: body.errors?.file ?? body.message ?? (xhr.status === 413
                    ? 'The file is larger than the server allows.'
                    : `The upload failed (${xhr.status}).`),
            });
        });
        xhr.addEventListener('error', () => resolve({ error: 'The server could not be reached.' }));

        const data = new FormData();
        data.append('file', file);
        xhr.send(data);
    });
}

export function formatBytes(bytes) {
    if (bytes >= 1024 * 1024) return `${(bytes / 1024 / 1024).toFixed(1).replace(/\.0$/, '')} MB`;
    if (bytes >= 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${bytes} bytes`;
}

/** Fetch JSON from an admin endpoint, as the signed-in user. */
export async function getJson(url) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Zira-Impulse': 'true', 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (response.status === 409 && response.headers.has('X-Zira-Location')) {
        window.location.assign(response.headers.get('X-Zira-Location'));
        return new Promise(() => {});
    }
    if (!response.ok) throw new Error(`Request failed (${response.status})`);
    return response.json();
}
