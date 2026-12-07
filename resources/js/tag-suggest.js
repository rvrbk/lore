// Suggests tags in the comma separated tags fields, and after a "#" in fields marked data-hashtags.
const inputs = document.querySelectorAll('input[name="tags"], [data-hashtags]');

const HASHTAG = /(?<![\p{L}\p{N}_&#/])#([\p{L}\p{N}_-]+)$/u;

// Where the caret is inside a textarea, measured on a hidden copy of the text up to it.
const caretPosition = (area) => {
    const style = getComputedStyle(area);
    const mirror = document.createElement('div');
    ['boxSizing', 'width', 'padding', 'borderWidth', 'borderStyle', 'font', 'letterSpacing', 'lineHeight', 'tabSize', 'textTransform', 'wordSpacing']
        .forEach((property) => (mirror.style[property] = style[property]));
    Object.assign(mirror.style, { position: 'absolute', visibility: 'hidden', whiteSpace: 'pre-wrap', overflowWrap: 'break-word', top: '0', left: '0' });
    mirror.textContent = area.value.slice(0, area.selectionStart);
    const marker = mirror.appendChild(document.createElement('span'));
    marker.textContent = '\u200b';
    area.parentElement.append(mirror);
    const position = { top: marker.offsetTop + marker.offsetHeight - area.scrollTop, left: marker.offsetLeft };
    mirror.remove();

    return position;
};

if (inputs.length > 0) {
    let candidates = null;

    const load = async () => {
        if (candidates === null) {
            candidates = [];
            const response = await fetch(document.querySelector('meta[name="tag-suggestions-url"]')?.content ?? '', { headers: { Accept: 'application/json' } }).catch(() => null);
            candidates = response && response.ok ? await response.json() : [];
        }
    };

    const slug = (text) => text.trim().replace(/^#/, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

    inputs.forEach((input) => {
        const inText = input.hasAttribute('data-hashtags');
        const list = document.createElement('ul');
        list.hidden = true;
        list.className = `absolute z-20 mt-1 max-h-56 ${inText ? 'w-56' : 'w-full'} overflow-auto rounded-md border border-zinc-700 bg-zinc-900 py-1 text-left font-sans text-sm font-normal shadow-lg`;
        input.parentElement.classList.add('relative');
        input.after(list);
        input.setAttribute('autocomplete', 'off');

        let matches = [];
        let active = 0;

        // The part being typed: after the last comma in a tags field, after the "#" in text.
        const segment = () => {
            const before = input.value.slice(0, input.selectionStart ?? input.value.length);
            if (inText) {
                const word = before.match(HASHTAG)?.[1] ?? '';
                const inCode = (before.split('```').length - 1) % 2 === 1 || (before.slice(before.lastIndexOf('\n') + 1).split('`').length - 1) % 2 === 1;

                return { start: before.length - word.length, text: inCode || /^\d*$/.test(word) ? '' : word };
            }
            const start = before.lastIndexOf(',') + 1;

            return { start, text: before.slice(start) };
        };

        const close = () => {
            list.hidden = true;
            matches = [];
        };

        const render = () => {
            list.replaceChildren(...matches.map((match, index) => {
                const item = document.createElement('li');
                item.className = `flex cursor-pointer items-center justify-between px-3 py-1.5 ${index === active ? 'bg-zinc-800 text-zinc-100' : 'text-zinc-300'}`;
                const name = document.createElement('span');
                name.textContent = match.name;
                const kind = document.createElement('span');
                kind.className = 'text-xs text-zinc-500';
                kind.textContent = match.kind;
                item.append(name, kind);
                item.addEventListener('mousedown', (event) => {
                    event.preventDefault();
                    choose(index);
                });

                return item;
            }));
            list.hidden = matches.length === 0;
        };

        // Keep the list under the "#" line; a one-line field has it under the field.
        const place = () => {
            const caret = input.tagName === 'TEXTAREA' ? caretPosition(input) : { top: input.offsetHeight, left: 0 };
            list.style.top = `${input.offsetTop + Math.min(caret.top, input.offsetHeight)}px`;
            list.style.left = `${input.offsetLeft + Math.max(0, Math.min(caret.left, input.offsetWidth - list.offsetWidth))}px`;
        };

        const choose = (index) => {
            const { start } = segment();
            const end = input.selectionStart ?? input.value.length;
            if (inText) {
                const spaced = /^\s/.test(input.value.slice(end));
                input.setRangeText(`${matches[index].name}${spaced ? '' : ' '}`, start, end, 'end');
                if (spaced) {
                    input.setSelectionRange(input.selectionStart + 1, input.selectionStart + 1);
                }
                input.focus();
                input.dispatchEvent(new Event('input', { bubbles: true }));

                return close();
            }
            const rest = input.value.slice(end).replace(/^[^,]*/, '');
            const head = input.value.slice(0, start).replace(/\s*$/, '');
            input.value = `${head}${head === '' ? '' : ' '}${matches[index].name}, ${rest.replace(/^,\s*/, '')}`.replace(/,\s*$/, ', ');
            close();
            input.focus();
            input.dispatchEvent(new Event('input', { bubbles: true }));
        };

        const update = async () => {
            await load();
            const needle = slug(segment().text);
            if (needle === '') {
                return close();
            }
            const used = new Set(inText ? [] : input.value.split(',').map(slug));
            matches = candidates
                .filter((candidate) => candidate.name.includes(needle) && !used.has(candidate.name))
                .sort((a, b) => Number(b.name.startsWith(needle)) - Number(a.name.startsWith(needle)))
                .slice(0, 8);
            active = 0;
            render();
            if (inText && !list.hidden) {
                place();
            }
        };

        input.addEventListener('input', update);
        input.addEventListener('blur', close);
        input.addEventListener('click', close);
        input.addEventListener('keydown', (event) => {
            if (list.hidden || event.ctrlKey || event.metaKey || event.altKey) {
                return;
            }
            if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
                return close();
            }
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                active = (active + (event.key === 'ArrowDown' ? 1 : -1) + matches.length) % matches.length;
                render();
            } else if (event.key === 'Enter' || event.key === 'Tab') {
                event.preventDefault();
                choose(active);
            } else if (event.key === 'Escape') {
                // Close only the list, not the dialog or editor around it.
                event.preventDefault();
                event.stopPropagation();
                close();
            }
        });
    });
}
