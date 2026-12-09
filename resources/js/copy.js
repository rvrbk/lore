// Copy buttons for ordinary values. Secrets use the vault's own, which clears the clipboard again.
document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy-value]');
    if (!button) {
        return;
    }

    const label = button.textContent;
    try {
        await copy(button.dataset.copyValue, 'copyParagraphs' in button.dataset);
        button.textContent = 'Copied';
    } catch {
        button.textContent = 'Failed';
    }
    setTimeout(() => (button.textContent = label), 1500);
});

/**
 * Rich editors such as LinkedIn's drop blank lines from plain text, so paragraph text also goes on
 * the clipboard as HTML, one <p> per paragraph and a <br> for each single line break.
 */
async function copy(value, asParagraphs) {
    if (!asParagraphs || !window.ClipboardItem) {
        return navigator.clipboard.writeText(value);
    }

    const escape = (text) => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const html = value
        .replace(/\r\n/g, '\n')
        .split(/\n{2,}/)
        .map((paragraph) => `<p>${escape(paragraph).replace(/\n/g, '<br>')}</p>`)
        .join('<p><br></p>');

    return navigator.clipboard.write([
        new ClipboardItem({
            'text/plain': new Blob([value], { type: 'text/plain' }),
            'text/html': new Blob([html], { type: 'text/html' }),
        }),
    ]);
}
