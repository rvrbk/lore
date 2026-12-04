const slides = [...document.querySelectorAll('.slide')];
const exit = document.querySelector('[data-deck-exit]');
let current = 0;

const show = (index) => {
    current = Math.min(Math.max(index, 0), slides.length - 1);
    slides.forEach((slide, i) => slide.classList.toggle('current', i === current));
    history.replaceState(null, '', `${location.search}#${current + 1}`);
};

const fit = () => document.body.style.setProperty('--scale', Math.min(innerWidth / 1920, innerHeight / 1080));

const markOverflow = () => slides.forEach((slide) => {
    const content = slide.querySelector('.content');
    slide.classList.toggle('overflowing', content.scrollHeight > content.clientHeight + 1 || content.scrollWidth > content.clientWidth + 1);
});

addEventListener('resize', fit);
addEventListener('hashchange', () => show((parseInt(location.hash.slice(1), 10) || 1) - 1));
addEventListener('keydown', (event) => {
    if (event.ctrlKey || event.metaKey || event.altKey) {
        return;
    }
    if (event.key === 'Escape') {
        location.href = exit.href;
    } else if (['ArrowRight', 'ArrowDown', 'PageDown', ' '].includes(event.key) && !event.target.closest('button, a')) {
        event.preventDefault();
        show(current + 1);
    } else if (['ArrowLeft', 'ArrowUp', 'PageUp'].includes(event.key)) {
        event.preventDefault();
        show(current - 1);
    }
});
addEventListener('click', (event) => {
    if (!event.target.closest('a, button')) {
        show(current + 1);
    }
});
document.querySelector('[data-deck-print]').addEventListener('click', (event) => {
    event.currentTarget.blur();
    print();
});

fit();
show((parseInt(location.hash.slice(1), 10) || 1) - 1);
addEventListener('load', () => document.fonts.ready.then(() => {
    markOverflow();
    if (new URLSearchParams(location.search).has('print')) {
        print();
    }
}));
