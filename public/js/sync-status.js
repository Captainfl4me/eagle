/*
 * Profile page: live sync progress for the bank accounts section.
 *
 * If any account is queued/running, poll the bank-accounts.statuses endpoint
 * every 2s and re-render the status chips until all syncs settle.
 *
 * Loaded as an external same-origin script because the app's
 * Content-Security-Policy (script-src 'self') forbids inline scripts.
 *
 * User-facing strings come from data-i18n-* attributes rendered by the
 * profile view (so they follow the display language); the English literals
 * below are fallbacks when the attributes are absent.
 */
document.addEventListener('DOMContentLoaded', () => {
    const list = document.getElementById('bank-accounts-list');
    if (!list) {
        return;
    }

    const statusUrl = list.dataset.statusUrl;

    const i18n = {
        stale: list.dataset.i18nSyncStale || 'previous sync was interrupted · sync again',
        queued: list.dataset.i18nQueued || 'queued…',
        syncing: list.dataset.i18nSyncing || 'Syncing…',
        synced: list.dataset.i18nSynced || 'synced :date',
        syncFailed: list.dataset.i18nSyncFailed || 'sync failed',
        neverSynced: list.dataset.i18nNeverSynced || 'Never synced',
    };

    const escapeHtml = (text) => String(text ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');

    function renderStatus(account) {
        if (account.claim_stale) {
            return '<span class="sync-chip sync-chip-failed">' + escapeHtml(i18n.stale) + '</span>';
        }
        if (account.status === 'queued') {
            return '<span class="sync-chip">' + escapeHtml(i18n.queued) + '</span>';
        }
        if (account.status === 'running') {
            return '<span class="sync-chip"><span class="sync-progress" aria-hidden="true"></span> ' + escapeHtml(i18n.syncing)
                + (account.result ? ' ' + escapeHtml(account.result) : '')
                + '</span>';
        }
        if (account.status === 'done') {
            return '<span class="sync-chip sync-chip-done">' + escapeHtml(i18n.synced.replace(':date', () => account.synced_at)) + '</span>'
                + ' <span class="text-xs text-muted">' + escapeHtml(account.result) + '</span>';
        }
        if (account.status === 'failed') {
            return '<span class="sync-chip sync-chip-failed">' + escapeHtml(account.result || i18n.syncFailed) + '</span>';
        }

        return '<span class="text-xs text-muted">' + escapeHtml(i18n.neverSynced) + '</span>';
    }

    async function poll() {
        let anyActive = false;
        try {
            const res = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            for (const account of data.accounts || []) {
                const active = !account.claim_stale && (account.status === 'queued' || account.status === 'running');
                const container = list.querySelector('[data-sync-for="' + account.id + '"]');
                if (container) {
                    container.innerHTML = renderStatus(account);
                    container.toggleAttribute('data-active', active);
                }
                const button = document.querySelector('[data-sync-button="' + account.id + '"]');
                if (button) {
                    button.disabled = active;
                }
                if (active) {
                    anyActive = true;
                }
            }
        } catch (e) {
            anyActive = list.querySelector('[data-active]') !== null;
        }

        if (anyActive) {
            setTimeout(poll, 2000);
        }
    }

    // Only start polling when a sync is actually in progress.
    if (list.querySelector('[data-active]')) {
        poll();
    }
});
