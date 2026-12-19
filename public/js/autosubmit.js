/*
 * Progressive enhancement: submit the enclosing form when a
 * <select data-autosubmit> changes. Without JS the form's submit button
 * does the same job, so nothing breaks. CSP-safe (external file, no
 * inline handlers), like confirm.js and modal.js.
 */
document.addEventListener('change', (event) => {
    const select = event.target.closest('select[data-autosubmit]');
    if (select && select.form) {
        select.form.requestSubmit();
    }
});
