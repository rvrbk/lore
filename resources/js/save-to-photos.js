// A plain download link on a phone only offers Files. The share sheet is how an image reaches Photos:
// fetch it, hand it over as a file and let the phone offer "Save Image". The button only shows where that works.
const supportsFileSharing = (() => {
    if (!navigator.canShare) {
        return false;
    }

    try {
        return navigator.canShare({ files: [new File([''], 'test.png', { type: 'image/png' })] });
    } catch {
        return false;
    }
})();

document.documentElement.classList.toggle('can-share-files', supportsFileSharing);

document.querySelectorAll('[data-save-to-photos]').forEach((button) => {
    button.hidden = !supportsFileSharing;
});

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-save-to-photos]');
    if (!button) {
        return;
    }

    const label = button.textContent;
    try {
        const response = await fetch(button.dataset.saveToPhotos);
        const blob = await response.blob();
        const file = new File([blob], button.dataset.filename, { type: blob.type });

        await navigator.share({ files: [file] });
    } catch (error) {
        if (error.name !== 'AbortError') {
            button.textContent = 'Failed';
            setTimeout(() => (button.textContent = label), 1500);
        }
    }
});
