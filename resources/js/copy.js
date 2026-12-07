// Copy buttons for ordinary values. Secrets use the vault's own, which clears the clipboard again.
document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy-value]');
    if (!button) {
        return;
    }

    const label = button.textContent;
    try {
        await navigator.clipboard.writeText(button.dataset.copyValue);
        button.textContent = 'Copied';
    } catch {
        button.textContent = 'Failed';
    }
    setTimeout(() => (button.textContent = label), 1500);
});
