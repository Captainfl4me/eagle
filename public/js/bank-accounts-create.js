/*
 * Bank account create page: "Check connection" account picker + "enter manually" toggles.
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

    const checkButton = document.getElementById('check-connection');
    if (!checkButton) {
        return;
    }

    const hint = document.getElementById('check-connection-hint');
    const accountsArea = document.getElementById('accounts-area');
    const form = document.getElementById('bank-account-form');

    const inputClasses = 'w-full px-4 py-2 rounded-lg border border-line bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent';

    /*
     * Visual validation: inputs that fail the browser's native form checks
     * (required, pattern, ...) get a red border on top of the popup message.
     * 'invalid' does not bubble, so listen in the capture phase.
     */
    if (form) {
        form.addEventListener('invalid', (event) => {
            const target = event.target;
            if (!(target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement || target instanceof HTMLSelectElement)) {
                return;
            }
            // For a radio inside an account card, highlight the card itself.
            const card = target.type === 'radio' ? target.closest('label') : null;
            (card || target).classList.add('input-invalid');
        }, true);
        // Clear the red border as soon as the field is edited again.
        form.addEventListener('input', (event) => {
            const target = event.target;
            if (target instanceof HTMLElement) {
                target.classList.remove('input-invalid');
                const card = target.closest('label');
                if (card) {
                    card.classList.remove('input-invalid');
                }
            }
        });
    }

    // Manual fallback: swap the cards for a plain account-id text input.
    document.getElementById('account-id-manual').addEventListener('click', () => {
        const previous = document.querySelector('#accounts-area input[name="account_id"]:checked');
        accountsArea.innerHTML =
            '<input type="text" name="account_id" id="account_id" required placeholder="e.g., 73941722595" class="' + inputClasses + '" />';
        const input = document.getElementById('account_id');
        input.value = previous ? previous.value : (accountsArea.dataset.manualLabel || '');
        hint.textContent = '';
        input.focus();
    });

    checkButton.addEventListener('click', async () => {
        hint.textContent = 'Contacting your bank via woob…';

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
                    extra_options: document.getElementById('extra_options').value,
                }),
            });
            const data = await res.json();
            if (!res.ok || data.error) {
                hint.textContent = 'Connection failed: ' + (data.error || res.statusText);
                return;
            }

            const accounts = data.accounts || [];
            renderAccountCards(accounts);
            hint.textContent = accounts.length
                ? 'Connection OK — ' + accounts.length + ' account(s) found. Pick the one to import.'
                : 'Connection OK, but this backend returned no account — enter the id manually.';
        } catch (e) {
            hint.textContent = 'Connection failed: ' + e.message;
        }
    });

    /**
     * One card per account: details + a radio button (name="account_id").
     * Clicking anywhere on the card selects it.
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

            const radio = document.createElement('input');
            radio.type = 'radio';
            radio.name = 'account_id';
            radio.value = accountId;
            radio.required = true;
            radio.id = 'account-id-' + index;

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

            left.appendChild(radio);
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
        manualButton.id = 'account-id-manual';
        manualButton.className = 'text-primary hover:underline clickable';
        manualButton.textContent = 'enter the id manually';
        manual.appendChild(document.createTextNode('or '));
        manual.appendChild(manualButton);
        manual.appendChild(document.createTextNode(' instead.'));
        list.appendChild(manual);

        accountsArea.appendChild(list);

        // Highlight the selected card and auto-select the first account.
        list.addEventListener('change', () => highlightSelectedCard());
        const first = list.querySelector('input[name="account_id"]');
        if (first) {
            first.checked = true;
        }
        highlightSelectedCard();

        // Re-bind the fresh manual button.
        manualButton.addEventListener('click', () => {
            const selected = list.querySelector('input[name="account_id"]:checked');
            accountsArea.innerHTML =
                '<input type="text" name="account_id" id="account_id" required placeholder="e.g., 73941722595" class="' + inputClasses + '" />';
            const input = document.getElementById('account_id');
            input.value = selected ? selected.value : '';
            hint.textContent = '';
            input.focus();
        });
    }

    function highlightSelectedCard() {
        accountsArea.querySelectorAll('label').forEach((card) => {
            const radio = card.querySelector('input[name="account_id"]');
            card.className = 'flex items-center justify-between gap-3 p-4 border border-line rounded-lg transition-colors clickable '
                + (radio && radio.checked ? 'bg-surface-alt' : 'bg-surface hover:bg-surface-alt');
        });
    }
});
