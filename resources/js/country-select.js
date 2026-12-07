// Turns <select data-searchable> into a type-to-filter list. The select stays in the form and holds the value.
const fold = (text) => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();

document.querySelectorAll('select[data-searchable]').forEach((select, number) => {
    const options = [...select.options].filter((option) => option.value !== '');
    const input = document.createElement('input');
    const list = document.createElement('ul');

    list.id = `searchable-${number}`;
    list.hidden = true;
    list.setAttribute('role', 'listbox');
    list.className = 'absolute z-20 mt-1 max-h-56 w-full min-w-56 overflow-auto rounded-md border border-zinc-700 bg-zinc-900 py-1 text-sm shadow-lg';

    input.type = 'text';
    input.className = select.className;
    input.placeholder = select.options[0].text;
    input.autocomplete = 'off';
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-label', select.getAttribute('aria-label'));
    input.setAttribute('aria-controls', list.id);
    input.setAttribute('aria-expanded', 'false');

    select.hidden = true;
    select.after(input, list);

    let matches = [];
    let active = 0;
    let typed = false;

    const show = () => {
        input.value = select.value === '' ? '' : select.selectedOptions[0].text;
    };

    const close = () => {
        list.hidden = true;
        typed = false;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    };

    const choose = (option) => {
        select.value = option ? option.value : '';
        select.dispatchEvent(new Event('change', { bubbles: true }));
        show();
        close();
    };

    const highlight = () => {
        [...list.children].forEach((item, index) => {
            item.className = `cursor-pointer px-3 py-1.5 ${index === active ? 'bg-zinc-800 text-zinc-100' : 'text-zinc-300'}`;
            item.setAttribute('aria-selected', String(index === active));
        });
        const item = list.children[active];
        if (item) {
            input.setAttribute('aria-activedescendant', item.id);
            item.scrollIntoView({ block: 'nearest' });
        }
    };

    const open = () => {
        const needle = typed ? fold(input.value.trim()) : '';
        // An exact code first, then names that start with the search, then names that contain it.
        const rank = (option) => (fold(option.value) === needle ? 0 : fold(option.text).startsWith(needle) ? 1 : 2);
        matches = needle === ''
            ? options
            : options.filter((option) => rank(option) < 2 || fold(option.text).includes(needle)).sort((a, b) => rank(a) - rank(b));
        active = needle === '' ? Math.max(matches.findIndex((option) => option.selected), 0) : 0;
        list.replaceChildren(...matches.map((option, index) => {
            const item = document.createElement('li');
            item.id = `${list.id}-${index}`;
            item.setAttribute('role', 'option');
            item.textContent = option.text;
            item.addEventListener('mousedown', (event) => {
                event.preventDefault();
                choose(option);
            });

            return item;
        }));
        list.hidden = matches.length === 0;
        input.setAttribute('aria-expanded', String(!list.hidden));
        highlight();
    };

    input.addEventListener('focus', () => {
        input.select();
        open();
    });
    input.addEventListener('click', () => list.hidden && open());
    input.addEventListener('input', () => {
        typed = true;
        open();
    });
    input.addEventListener('blur', () => {
        if (typed) {
            choose(input.value.trim() === '' ? null : matches[active] ?? select.selectedOptions[0]);
        } else {
            show();
            close();
        }
    });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (list.hidden) {
                open();
            } else {
                active = (active + (event.key === 'ArrowDown' ? 1 : -1) + matches.length) % matches.length;
                highlight();
            }
        } else if (event.key === 'Enter' && !list.hidden) {
            event.preventDefault();
            choose(typed && input.value.trim() === '' ? null : matches[active]);
        } else if (event.key === 'Escape' && !list.hidden) {
            event.stopPropagation();
            show();
            close();
        }
    });

    show();
});
