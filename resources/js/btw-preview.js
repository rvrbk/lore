// Shows the BTW and total while a bookkeeping form is filled in. The server does the booked calculation.
const cents = (text) => {
    const value = (text || '').replace(/[\s€]/g, '');
    const grouped = value.match(/^(\d{1,3}(?:\.\d{3})+),(\d{1,2})$/);
    const plain = value.match(/^(\d+)(?:[.,](\d{1,2}))?$/);
    const match = grouped || plain;

    return match ? Number(match[1].replaceAll('.', '')) * 100 + Number((match[2] || '').padEnd(2, '0')) : null;
};

const euros = (amount) => '€ ' + (amount / 100).toLocaleString('nl-NL', { minimumFractionDigits: 2 });

document.querySelectorAll('form[data-btw-form]').forEach((form) => {
    const total = form.querySelector('[data-btw-total]');

    if (!total) {
        return;
    }

    const { amount, btw, treatment, rate, foreign_rate: foreignRate } = form.elements;

    const update = () => {
        const chosen = treatment.selectedOptions[0].dataset.btwRate;
        // Hundredths of a percent, so the rounding matches the server's.
        const basisPoints = chosen === 'field' ? (foreignRate ? cents(foreignRate.value) : Number(rate.value) * 100) : Number(chosen) * 100;
        const base = cents(amount.value);
        const calculated = base === null || basisPoints === null ? null : Math.floor((base * basisPoints + 5000) / 10000);

        btw.placeholder = calculated === null ? '' : (calculated / 100).toFixed(2).replace('.', ',');

        const tax = chosen === '0' ? 0 : (btw.value.trim() === '' ? calculated : cents(btw.value));
        const reverseCharged = ['purchase_nl_reverse', 'purchase_non_eu', 'purchase_eu'].includes(treatment.value);

        if (base === null || tax === null) {
            total.textContent = '';
        } else if (reverseCharged) {
            total.textContent = `You pay ${euros(base)}. BTW ${euros(tax)} is reverse charged: owed and deducted on your return.`;
        } else {
            total.textContent = `BTW ${euros(tax)} · total ${euros(base + tax)}`;
        }
    };

    form.addEventListener('input', update);
    form.addEventListener('change', update);
    update();
});
