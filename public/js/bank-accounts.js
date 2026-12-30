/*
 * Bank account create page: "Check connection" multi-account picker + manual toggles.
 *
 * Loaded as an external same-origin script because the app's
 * Content-Security-Policy (script-src 'self') forbids inline <script> blocks
 * and inline event handlers.
 *
 * User-facing strings come from data-i18n-* attributes rendered on
 * #bank-account-form by the create view (so they follow the display
 * language); the English literals below are fallbacks.
 */
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('bank-account-form');

    const i18n = {
        backendPlaceholder: form?.dataset.i18nBackendPlaceholder || 'e.g., cragr',
        accountIdPlaceholder: form?.dataset.i18nAccountIdPlaceholder || 'e.g., 73941722595',
        contacting: form?.dataset.i18nContacting || 'Contacting your bank via woob…',
        connectionFailed: form?.dataset.i18nConnectionFailed || 'Connection failed: ',
        connectionOk: form?.dataset.i18nConnectionOk || 'Connection OK — :count account(s) found. Tick the one(s) to import.',
        connectionOkNone: form?.dataset.i18nConnectionOkNone || 'Connection OK, but this backend returned no account — enter the id manually.',
        enterIdManually: form?.dataset.i18nEnterIdManually || 'enter the id manually',
        or: form?.dataset.i18nOr ?? 'or ',
        instead: form?.dataset.i18nInstead ?? ' instead.',
    };

    const moduleOptionGroups = document.querySelectorAll('[data-module-options-for]');

    function hasCredentials() {
        if (['login', 'password'].some((id) => (document.getElementById(id)?.value || '').trim() !== '')) {
            return true;
        }
        const raw = document.getElementById('extra_options')?.value || '';
        return raw.split(/\r\n|\r|\n/).some((line) => {
            const trimmed = line.trim();
            return trimmed !== '' && !trimmed.startsWith('#');
        });
    }

    function hasExtraOption(key) {
        const raw = document.getElementById('extra_options')?.value || '';
        let value = null;
        raw.split(/\r\n|\r|\n/).forEach((line) => {
            const trimmed = line.trim();
            if (trimmed === '' || trimmed.startsWith('#')) {
                return;
            }
            const separator = trimmed.indexOf('=');
            if (separator !== -1 && trimmed.slice(0, separator).trim() === key) {
                value = trimmed.slice(separator + 1).trim();
            }
        });
        return value !== null && value !== '';
    }

    function refreshModuleOptions() {
        const backend = document.getElementById('backend')?.value || '';
        const credentialsProvided = hasCredentials();
        moduleOptionGroups.forEach((group) => {
            const active = group.dataset.moduleOptionsFor === backend;
            group.classList.toggle('hidden', !active);
            group.querySelectorAll('[data-module-option]').forEach((field) => {
                field.disabled = !active || !credentialsProvided;
                field.required = active && credentialsProvided && field.dataset.required === '1' && !hasExtraOption(field.dataset.optionKey);
            });
        });
    }

    function bindBackendField() {
        const backend = document.getElementById('backend');
        if (backend) {
            backend.addEventListener('input', refreshModuleOptions);
            backend.addEventListener('change', refreshModuleOptions);
        }
    }

    function getModuleOptions() {
        const values = {};
        document.querySelectorAll('[data-module-options-for]:not(.hidden) [data-module-option]:not(:disabled)').forEach((field) => {
            values[field.dataset.optionKey] = field.value;
        });
        return values;
    }

    function validateModuleOptions() {
        for (const field of document.querySelectorAll('#module-options [data-module-option]:required')) {
            if (!field.checkValidity()) {
                field.reportValidity();
                return false;
            }
        }
        return true;
    }

    bindBackendField();
    ['login', 'password', 'extra_options'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', refreshModuleOptions);
    });
    refreshModuleOptions();

    // "enter manually" swaps the backend dropdown for a free-text input.
    const backendToggle = document.getElementById('backend-manual-toggle');
    if (backendToggle) {
        backendToggle.addEventListener('click', () => {
            const current = document.getElementById('backend').value;
            document.getElementById('backend-field').innerHTML =
                '<input type="text" name="backend" id="backend" required placeholder="' + i18n.backendPlaceholder + '" class="input" />';
            const input = document.getElementById('backend');
            input.value = current;
            bindBackendField();
            refreshModuleOptions();
            input.focus();
        });
    }

    const hint = document.getElementById('check-connection-hint');
    const accountsArea = document.getElementById('accounts-area');

    const setHint = (message, isError = false) => {
        hint.textContent = message;
        hint.classList.toggle('connection-error', isError);
    };

    const inputClasses = 'input';

    /*
     * Visual validation: inputs that fail the browser's native form checks
     * (required, pattern, ...) get a red border on top of the popup message.
     * 'invalid' does not bubble, so listen in the capture phase.
     * Runs on every page with a #bank-account-form (create + rename).
     */
    if (form) {
        form.addEventListener('invalid', (event) => {
            const target = event.target;
            if (!(target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement || target instanceof HTMLSelectElement)) {
                return;
            }
            target.classList.add('input-invalid');
        }, true);
        // Clear the red border as soon as the field is edited again.
        form.addEventListener('input', (event) => {
            const target = event.target;
            if (target instanceof HTMLElement) {
                target.classList.remove('input-invalid');
            }
        });
    }

    // The rest only applies to the create page's account picker.
    const checkButton = document.getElementById('check-connection');
    if (!checkButton) {
        return;
    }

    // Manual fallback: swap the cards for a plain account-id text input.
    document.getElementById('account-id-manual').addEventListener('click', () => {
        const previous = document.querySelector('#accounts-area input[type="checkbox"]:checked');
        accountsArea.innerHTML =
            '<input type="text" id="account_id" required placeholder="' + i18n.accountIdPlaceholder + '" class="' + inputClasses + '" />';
        const input = document.getElementById('account_id');
        input.value = previous ? previous.value : (accountsArea.dataset.manualLabel || '');
        // The account is named after its id server-side (no woob label here).
        input.addEventListener('input', syncSelection);
        syncSelection();
        setHint('');
        input.focus();
    });

    checkButton.addEventListener('click', async () => {
        setHint('');
        if (!validateModuleOptions()) {
            return;
        }
        checkButton.disabled = true;
        checkButton.setAttribute('aria-busy', 'true');
        setHint(i18n.contacting);

        try {
            const res = await fetch(checkButton.dataset.url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': checkButton.dataset.csrf,
                },
                body: JSON.stringify({
                    backend: document.getElementById('backend').value,
                    login: document.getElementById('login').value,
                    password: document.getElementById('password').value,
                    module_options: getModuleOptions(),
                    extra_options: document.getElementById('extra_options').value,
                }),
            });
            const data = await res.json();
            if (!res.ok || data.error) {
                const validationMessage = data.errors
                    ? Object.values(data.errors).flat().join(' ')
                    : data.message;
                setHint(i18n.connectionFailed + (data.error || validationMessage || res.statusText), true);
                return;
            }

            const accounts = data.accounts || [];
            renderAccountCards(accounts);
            setHint(
                accounts.length
                    ? i18n.connectionOk.replace(':count', () => accounts.length)
                    : i18n.connectionOkNone,
            );
        } catch (e) {
            setHint(i18n.connectionFailed + e.message, true);
        } finally {
            checkButton.disabled = false;
            checkButton.removeAttribute('aria-busy');
        }
    });

    /**
     * One card per account: details + a checkbox. Clicking anywhere on the
     * card toggles it. Every ticked card is added on submit (multi-select).
     */
    function renderAccountCards(accounts) {
        accountsArea.innerHTML = '';

        const list = document.createElement('div');
        list.className = 'space-y-2';

        accounts.forEach((account, index) => {
            const accountId = account.account_id || account.id || '';
            const card = document.createElement('label');
            card.className = 'flex items-center justify-between gap-3 p-4 border border-line rounded-lg bg-surface hover:bg-surface-alt transition-colors clickable';

            const left = document.createElement('div');
            left.className = 'flex items-center gap-3 min-w-0';

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.id = 'account-id-' + index;
            // Without an explicit value a checkbox submits "on", which would
            // end up stored as the account id.
            checkbox.value = accountId;
            // The woob label becomes the account name (renamable later).
            checkbox.dataset.label = account.label || accountId;

            const texts = document.createElement('div');
            texts.className = 'min-w-0';
            const name = document.createElement('p');
            name.className = 'font-medium';
            name.textContent = account.label || accountId;
            const idLine = document.createElement('p');
            idLine.className = 'text-xs text-muted';
            idLine.textContent = accountId + (account.type ? ' · ' + account.type : '');
            texts.appendChild(name);
            texts.appendChild(idLine);

            left.appendChild(checkbox);
            left.appendChild(texts);

            const balance = document.createElement('span');
            balance.className = 'text-sm font-semibold';
            balance.textContent = account.balance !== undefined
                ? account.balance + ' ' + (account.currency || '')
                : '';

            card.appendChild(left);
            card.appendChild(balance);
            list.appendChild(card);
        });

        // Keep the manual fallback reachable below the cards.
        const manual = document.createElement('p');
        manual.className = 'mt-2 text-xs text-muted';
        const manualButton = document.createElement('button');
        manualButton.type = 'button';
        manualButton.className = 'text-primary hover:underline clickable';
        manualButton.textContent = i18n.enterIdManually;
        manual.appendChild(document.createTextNode(i18n.or));
        manual.appendChild(manualButton);
        manual.appendChild(document.createTextNode(i18n.instead));
        list.appendChild(manual);

        accountsArea.appendChild(list);

        list.addEventListener('change', () => {
            highlightSelectedCards();
            syncSelection();
        });
        manualButton.addEventListener('click', () => {
            const checked = list.querySelector('input[type="checkbox"]:checked');
            accountsArea.innerHTML =
                '<input type="text" id="account_id" required placeholder="' + i18n.accountIdPlaceholder + '" class="' + inputClasses + '" />';
            const input = document.getElementById('account_id');
            input.value = checked ? checked.value : '';
            input.addEventListener('input', syncSelection);
            syncSelection();
            setHint('');
            input.focus();
        });

        // Pre-tick the first account; the selection field tracks what is ticked.
        const first = list.querySelector('input[type="checkbox"]');
        if (first) {
            first.checked = true;
        }
        highlightSelectedCards();
        syncSelection();
    }

    /** Keep the hidden selection field in sync: [{id, label}, ...] as JSON. */
    function syncSelection() {
        const hidden = document.getElementById('account-selection');
        if (!hidden) {
            return;
        }
        const manual = document.getElementById('account_id');
        if (manual) {
            hidden.value = manual.value ? JSON.stringify([{ id: manual.value, label: '' }]) : '';
            return;
        }
        const checked = accountsArea.querySelectorAll('input[type="checkbox"]:checked');
        hidden.value = JSON.stringify(
            Array.from(checked).map((checkbox) => ({ id: checkbox.value, label: checkbox.dataset.label || '' }))
        );
    }

    function highlightSelectedCards() {
        accountsArea.querySelectorAll('label').forEach((card) => {
            const checkbox = card.querySelector('input[type="checkbox"]');
            card.className = 'flex items-center justify-between gap-3 p-4 border border-line rounded-lg transition-colors clickable '
                + (checkbox && checkbox.checked ? 'bg-surface-alt' : 'bg-surface hover:bg-surface-alt');
        });
    }
});
