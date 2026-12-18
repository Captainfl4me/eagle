/*
 * CSP-safe modal toggling: inline event handlers are blocked by the app's
 * Content-Security-Policy (script-src 'self'), like confirm.js.
 *
 * Usage:
 *   <button data-modal-open="modal-id">       opens the modal
 *   <div id="modal-id" data-modal [hidden]>   the modal overlay; the optional
 *                                             hidden attribute starts it closed
 *   <button data-modal-close>                 closes the enclosing modal
 *
 * The overlay also closes on a backdrop click (a click on the overlay itself,
 * not its panel) and on the Escape key.
 */

function openModal(modal) {
    modal.hidden = false;
    const focusable = modal.querySelector('select, input:not([type="hidden"]), textarea, button');
    if (focusable) {
        focusable.focus();
    }
}

function closeModal(modal) {
    modal.hidden = true;
}

document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-modal-open]');
    if (opener) {
        const modal = document.getElementById(opener.dataset.modalOpen);
        if (modal) {
            openModal(modal);
        }
        return;
    }

    const closer = event.target.closest('[data-modal-close]');
    if (closer) {
        const modal = closer.closest('[data-modal]');
        if (modal) {
            closeModal(modal);
        }
        return;
    }

    // Backdrop click: only close when the overlay itself was the click target.
    const modal = event.target.closest('[data-modal]');
    if (modal && event.target === modal) {
        closeModal(modal);
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') {
        return;
    }

    for (const modal of document.querySelectorAll('[data-modal]:not([hidden])')) {
        closeModal(modal);
    }
});
