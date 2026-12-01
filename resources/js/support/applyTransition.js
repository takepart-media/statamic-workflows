/**
 * Run a transition from a page of your own (Statamic.$workflows.applyTransition):
 * POST to its apply URL, toast, then go where the server says or reload.
 *
 * Only for transitions without a dialog — an action with `needs_pick` (manual
 * assignment) or `needs_site_pick` (localization) needs the pickers of the
 * default summary or the entry editor's panel; `canApplyDirectly()` tells them
 * apart.
 *
 *   await applyTransition({ action, url: applyUrls[action.transition.name], axios })
 */
export function canApplyDirectly(action) {
    return !!action?.can_apply && !action.needs_pick && !action.needs_site_pick;
}

export async function applyTransition({ action, url, payload = {}, axios = null }) {
    if (!url) return false;

    try {
        const response = axios
            ? (await axios.post(url, payload)).data
            : await (await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                body: JSON.stringify(payload),
            })).json();

        window.Statamic?.$toast?.success(__('workflows::messages.applied', { action: action?.transition?.label ?? '' }));

        const next = response?.data?.url;
        if (next) window.location.href = next;
        else window.location.reload();

        return true;
    } catch (e) {
        window.Statamic?.$toast?.error(e?.response?.data?.message || __('workflows::messages.transition_error'));

        return false;
    }
}
