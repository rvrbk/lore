const board = document.querySelector('[data-prospect-board]');

if (board) {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    let dragged = null;
    let origin = null;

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

    board.addEventListener('dragover', (event) => {
        setScroll(event.clientX);
        const column = event.target.closest('[data-column]');
        if (!dragged || !column || column.hasAttribute('data-locked')) {
            return;
        }
        event.preventDefault();
        board.querySelectorAll('[data-column]').forEach((c) => c.classList.toggle('border-indigo-500', c === column));
    });

    board.addEventListener('drop', async (event) => {
        const column = event.target.closest('[data-column]');
        if (!dragged || !column || column.hasAttribute('data-locked') || column === origin) {
            return;
        }
        event.preventDefault();
        scrollSpeed = 0;
        placeByScore(column.querySelector('[data-dropzone]'), dragged);
        dragged.classList.remove(dragged.dataset.accentClass);
        dragged.dataset.accentClass = column.dataset.accent;
        dragged.classList.add(column.dataset.accent);
        updateCounts();

        const response = await fetch(board.dataset.moveUrl.replace('__ID__', dragged.dataset.prospectId), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ status: column.dataset.column }),
        }).catch(() => null);

        if (!response || !response.ok) {
            alert('Could not save the move. Reloading the board.');
            location.reload();
        }
    });

    board.addEventListener('dragend', () => {
        scrollSpeed = 0;
        dragged?.classList.remove('opacity-40');
        dragged = null;
        origin = null;
        board.querySelectorAll('[data-column]').forEach((c) => c.classList.remove('border-indigo-500'));
    });
}
