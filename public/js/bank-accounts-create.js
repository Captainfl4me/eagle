/*
 * Bank account create page: "List accounts" helper + "enter manually" toggle.
 *
 * Loaded as an external same-origin script because the app's
 * Content-Security-Policy (script-src 'self') forbids inline <script> blocks
 * and inline event handlers.
 */
document.addEventListener('DOMContentLoaded', () => {
    // "enter manually" swaps the backend dropdown for a free-text input.
    const backendToggle = document.getElementById('backend-manual-toggle');
    if (backendToggle) {
        backendToggle.addEventListener('click', () => {
            const current = document.getElementById('backend').value;
            document.getElementById('backend-field').innerHTML =
                '<input type="text" name="backend" id="backend" required placeholder="e.g., cragr" class="w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent" />';
            const input = document.getElementById('backend');
            input.value = current;
            input.focus();
        });
    }

    const listButton = document.getElementById('list-accounts');
    if (!listButton) {
        return;
    }

    listButton.addEventListener('click', async () => {
        const hint = document.getElementById('list-accounts-hint');
        const datalist = document.getElementById('woob-accounts');
        hint.textContent = 'Contacting your bank via woob…';

        try {
            const res = await fetch(listButton.dataset.url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': listButton.dataset.csrf,
                },
                body: JSON.stringify({
                    backend: document.getElementById('backend').value,
                    login: document.getElementById('login').value,
                    password: document.getElementById('password').value,
                    extra_options: document.getElementById('extra_options').value,
                }),
            });
            const data = await res.json();
            if (!res.ok || data.error) {
                hint.textContent = 'Could not list accounts: ' + (data.error || res.statusText);
                return;
            }
            datalist.innerHTML = '';
            for (const account of data.accounts) {
                const option = document.createElement('option');
                option.value = account.account_id || account.id || '';
                option.label = [
                    account.label,
                    account.balance !== undefined ? account.balance + ' ' + (account.currency || '') : null,
                ].filter(Boolean).join(' — ');
                datalist.appendChild(option);
            }
            hint.textContent = data.accounts.length
                ? data.accounts.length + ' account(s) found — pick one or type the id manually.'
                : 'No accounts returned by this backend — type the id manually.';
        } catch (e) {
            hint.textContent = 'Could not list accounts: ' + e.message;
        }
    });
});
