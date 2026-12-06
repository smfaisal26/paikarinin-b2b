// Mobile menu toggle
document.querySelectorAll('[data-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => document.getElementById(btn.dataset.toggle)?.classList.toggle('hidden'));
});

// Live wholesale price quote on the product page
const box = document.querySelector('[data-quote-url]');
if (box) {
    const input = box.querySelector('input[name=qty]');
    const step = Number(input.step) || 1;
    const fmt = (n) => box.dataset.currency + Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    let timer;

    const refresh = async () => {
        const qty = Number(input.value) || 0;
        if (qty < 1) return;
        const res = await fetch(`${box.dataset.quoteUrl}?qty=${qty}`, { headers: { Accept: 'application/json' } });
        if (!res.ok) return;
        const q = await res.json();
        if (!q.price_visible) return;
        box.querySelector('[data-unit]').textContent = fmt(q.unit_price);
        box.querySelector('[data-total]').textContent = fmt(q.total);
        const err = box.querySelector('[data-errors]');
        err.textContent = q.quantity_errors.join(' • ');
        err.classList.toggle('hidden', q.quantity_errors.length === 0);
        box.querySelectorAll('[data-tier]').forEach((row) => {
            const active = Number(row.dataset.tier) <= qty && (!row.nextElementSibling || Number(row.nextElementSibling.dataset.tier) > qty);
            row.classList.toggle('bg-brand-50', active);
            row.classList.toggle('font-semibold', active);
        });
    };

    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(refresh, 250); });
    box.querySelectorAll('[data-step]').forEach((b) => b.addEventListener('click', () => {
        const min = Number(input.min) || 1;
        input.value = Math.max(min, (Number(input.value) || min) + Number(b.dataset.step) * step);
        refresh();
    }));
    refresh();
}

// Product gallery: click a thumbnail to show it large
document.querySelectorAll('[data-thumb]').forEach((btn, _, all) => {
    btn.addEventListener('click', () => {
        const main = document.querySelector('[data-main-image]');
        if (main) main.src = btn.dataset.thumb;
        all.forEach((b) => { b.classList.toggle('border-brand-600', b === btn); b.classList.toggle('border-transparent', b !== btn); });
    });
});

// Copy text (product description) to the clipboard, with a fallback for older phones
document.querySelectorAll('[data-copy-target]').forEach((btn) => {
    btn.addEventListener('click', async () => {
        const text = document.getElementById(btn.dataset.copyTarget)?.innerText.trim() ?? '';
        try {
            await navigator.clipboard.writeText(text);
        } catch {
            const ta = Object.assign(document.createElement('textarea'), { value: text });
            ta.style.position = 'fixed'; ta.style.opacity = '0';
            document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove();
        }
        const old = btn.textContent;
        btn.textContent = btn.dataset.copiedLabel;
        setTimeout(() => { btn.textContent = old; }, 2000);
    });
});

// Copy an input's value (referral link)
document.querySelectorAll('[data-copy-input]').forEach((btn) => {
    btn.addEventListener('click', async () => {
        const input = document.getElementById(btn.dataset.copyInput);
        if (!input) return;
        try { await navigator.clipboard.writeText(input.value); } catch { input.select(); document.execCommand('copy'); }
        const old = btn.textContent;
        btn.textContent = btn.dataset.copiedLabel;
        setTimeout(() => { btn.textContent = old; }, 2000);
    });
});
