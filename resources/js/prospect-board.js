const board = document.querySelector('[data-prospect-board]');

if (board) {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    let dragged = null;
    let origin = null;
    let originNext = null;
    let dropped = false;

    const filter = document.querySelector('[data-prospect-filter]');

    const updateCounts = () => {
        board.querySelectorAll('[data-column]').forEach((column) => {
            column.querySelector('[data-count]').textContent = column.querySelectorAll('[data-prospect-id]:not(.hidden)').length;
        });
    };

    /** Hides the cards that do not contain every word typed in the filter box. */
    const applyFilter = () => {
        const words = filter.value.toLowerCase().split(/\s+/).filter(Boolean);
        board.querySelectorAll('[data-prospect-id]').forEach((card) => {
            card.classList.toggle('hidden', !words.every((word) => card.dataset.search.includes(word)));
        });
        updateCounts();
    };

    filter?.addEventListener('input', applyFilter);

    /** Cards stay ordered by fit score, best first, like on reload. */
    const placeByScore = (zone, card) => {
        const score = Number(card.dataset.score);
        const before = [...zone.querySelectorAll('[data-prospect-id]')].find((other) => other !== card && Number(other.dataset.score) < score);
        zone.insertBefore(card, before ?? null);
    };

    board.addEventListener('dragstart', (event) => {
        const card = event.target.closest('[data-prospect-id]');
        if (!card) {
            return;
        }
        dragged = card;
        origin = card.closest('[data-column]');
        originNext = card.nextElementSibling;
        dropped = false;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', card.dataset.prospectId);
        requestAnimationFrame(() => card.classList.add('opacity-40'));
    });

    /** Scrolls the board sideways while a card is held near its left or right edge. */
    const EDGE = 80;
    let scrollSpeed = 0;
    const autoScroll = () => {
        if (scrollSpeed !== 0) {
            board.scrollLeft += scrollSpeed;
            requestAnimationFrame(autoScroll);
        }
    };
    const setScroll = (clientX) => {
        const box = board.getBoundingClientRect();
        const speed = clientX < box.left + EDGE ? -1 : clientX > box.right - EDGE ? 1 : 0;
        const wasIdle = scrollSpeed === 0;
        scrollSpeed = speed * 14;
        if (wasIdle && scrollSpeed !== 0) {
            requestAnimationFrame(autoScroll);
        }
    };

    const setAccent = (card, column) => {
        card.classList.remove(card.dataset.accentClass);
        card.dataset.accentClass = column.dataset.accent;
        card.classList.add(column.dataset.accent);
    };

    /** The card moves along with the pointer: it sits, dimmed, in the column it hovers, showing where it will land. */
    board.addEventListener('dragover', (event) => {
        setScroll(event.clientX);
        const column = event.target.closest('[data-column]');
        if (!dragged || !column || column.hasAttribute('data-locked')) {
            return;
        }
        event.preventDefault();
        if (dragged.closest('[data-column]') !== column) {
            placeByScore(column.querySelector('[data-dropzone]'), dragged);
            setAccent(dragged, column);
            updateCounts();
        }
        board.querySelectorAll('[data-column]').forEach((c) => c.classList.toggle('border-indigo-500', c === column));
    });

    board.addEventListener('drop', (event) => {
        if (dragged && event.target.closest('[data-column]')) {
            event.preventDefault();
            dropped = true;
        }
    });

    board.addEventListener('dragend', async () => {
        scrollSpeed = 0;
        const card = dragged;
        const from = origin;
        const next = originNext;
        dragged = null;
        origin = null;
        originNext = null;
        board.querySelectorAll('[data-column]').forEach((c) => c.classList.remove('border-indigo-500'));
        if (!card) {
            return;
        }
        card.classList.remove('opacity-40');

        const column = card.closest('[data-column]');
        if (!dropped) {
            from.querySelector('[data-dropzone]').insertBefore(card, next);
            setAccent(card, from);
            updateCounts();

            return;
        }
        if (column === from) {
            return;
        }

        const response = await fetch(board.dataset.moveUrl.replace('__ID__', card.dataset.prospectId), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ status: column.dataset.column }),
        }).catch(() => null);

        if (!response || !response.ok) {
            alert('Could not save the move. Reloading the board.');
            location.reload();
        }
    });
}
