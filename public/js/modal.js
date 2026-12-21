let activeOpener = null;

function openModal(modal, opener = null) {
    activeOpener = opener;
    if (modal.open) {
        modal.close();
    }
    modal.showModal();
    const initialFocus = modal.querySelector('[data-initial-focus]') || modal.querySelector('input:not([type="hidden"]), select, textarea, button');
    initialFocus?.focus();
}

function closeModal(modal) {
    if (modal.open) {
        modal.close();
    }
}

document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-modal-open]');
    if (opener) {
        const modal = document.getElementById(opener.dataset.modalOpen);
        if (modal) {
            openModal(modal, opener);
        }
        return;
    }

    const closer = event.target.closest('[data-modal-close]');
    if (closer) {
        closeModal(closer.closest('[data-modal]'));
        return;
    }

    const modal = event.target.closest('[data-modal]');
    if (modal && event.target === modal) {
        const rect = modal.getBoundingClientRect();
        const outside = event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom;
        if (outside) {
            closeModal(modal);
        }
    }
});

document.addEventListener('close', (event) => {
    if (event.target.matches('[data-modal]') && activeOpener) {
        activeOpener.focus();
        activeOpener = null;
    }
}, true);

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-modal][open]').forEach((modal) => openModal(modal));
});
