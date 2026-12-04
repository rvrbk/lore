// A page with several forms: submitting one reloads the page, so warn before typing in the others is lost.
document.querySelectorAll('[data-unsaved-guard]').forEach((root) => {
    const dirty = new Set();
    let submitting = false;

    root.addEventListener('input', (event) => event.target.form && dirty.add(event.target.form));

    document.addEventListener('submit', (event) => {
        if (event.defaultPrevented) {
            return;
        }
        if ([...dirty].some((form) => form !== event.target) && !confirm('You have unsaved changes elsewhere on this page. Continue and lose them?')) {
            event.preventDefault();
            return;
        }
        submitting = true;
    });

    window.addEventListener('beforeunload', (event) => {
        if (!submitting && dirty.size) {
            event.preventDefault();
        }
    });
});
