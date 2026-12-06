// Forms for the admin panel. Impulse visits only GET pages, so forms are sent
// with fetch and the server answers with JSON:
//   200 { redirect }            -> visit that page (it shows any flash message)
//   4xx { message, errors }     -> show the errors next to the fields
//   409 + X-Zira-Location       -> leave the app (e.g. the session expired)
import { reactive } from 'vue';
import { useZiraPage, useZiraVisit } from '../../../vendor/ziraphp/impulse/resources/js/index.js';

export function useForm(initial = {}) {
    const page = useZiraPage();
    const visit = useZiraVisit();

    const form = reactive({
        data: { ...initial },
        errors: {},
        message: null,
        processing: false,

        async post(url, { data = form.data, onSuccess } = {}) {
            form.processing = true;
            form.errors = {};
            form.message = null;
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                        'X-CSRF-Token': page.value.props.csrf ?? '',
                        'X-Zira-Impulse': 'true',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: toParams(data),
                });

                if (response.status === 409 && response.headers.has('X-Zira-Location')) {
                    window.location.assign(response.headers.get('X-Zira-Location'));
                    return;
                }

                const body = await response.json().catch(() => ({}));
                if (response.ok && body.redirect) {
                    onSuccess?.(body);
                    await visit(body.redirect);
                    return;
                }

                form.errors = body.errors ?? {};
                form.message = body.message
                    ?? (response.status === 403
                        ? 'You do not have permission to do that, or the page expired. Reload and try again.'
                        : `Something went wrong (${response.status}).`);
            } catch (error) {
                form.message = 'The server could not be reached. Check your connection and try again.';
            } finally {
                form.processing = false;
            }
        },
    });

    return form;
}

function toParams(data) {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(data)) {
        if (value === null || value === undefined) continue;
        if (Array.isArray(value)) {
            // PHP reads "key[]" as a list; an empty string stands for an empty list.
            if (value.length === 0) params.append(key, '');
            for (const item of value) params.append(`${key}[]`, String(item));
            continue;
        }
        params.append(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value));
    }
    return params;
}
