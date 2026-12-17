/*
 * CSP-safe replacement for inline onsubmit="return confirm(...)" handlers,
 * which are blocked by the app's Content-Security-Policy (script-src 'self').
 *
 * Usage: <form method="POST" ... data-confirm="Are you sure?">
 */
document.addEventListener('submit', (event) => {
    const form = event.target;
    const message = form instanceof HTMLFormElement ? form.dataset.confirm : null;
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});
