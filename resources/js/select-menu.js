// Styled replacement for the browser's own drop-down list of every <select> (ERP and public site).
//
// The <select> itself stays in the page untouched, so Livewire (wire:model), plain forms and inline
// onchange="this.form.submit()" keep working. We only swallow the click that would open the native
// list and show our own panel instead, appended to <body> so Livewire re-renders never wipe it.
// Phones and tablets keep the native picker, which is the better experience on touch.
//
// Opt out of one select with data-native.

const fine = window.matchMedia('(hover: hover) and (pointer: fine)');
const SEARCH_FROM = 9; // show a search box when a list has more options than this
const CHECK = '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 10.5l3.7 3.7 7.3-8"/></svg>';

let state = null; // { select, panel, rows, active, search, typed, typedAt }

const enhanceable = (el) =>
    el instanceof HTMLSelectElement && fine.matches && !el.multiple && !(el.size > 1) && !el.hasAttribute('data-native');

const isRtl = () => getComputedStyle(document.documentElement).direction === 'rtl';
const norm = (s) => s.toLowerCase().replace(/\s+/g, ' ').trim();

function readRows(select) {
    const rows = [];
    const walk = (nodes, group) => {
        for (const n of nodes) {
            if (n instanceof HTMLOptGroupElement) {
                rows.push({ heading: n.label });
                walk(n.children, n);
            } else if (n instanceof HTMLOptionElement && !n.hidden) {
                rows.push({ option: n, label: n.textContent.trim(), disabled: n.disabled || group?.disabled });
            }
        }
    };
    walk(select.children, null);
    return rows;
}

function open(select) {
    if (state?.select === select) return close();
    close();
    if (select.disabled) return;

    const rows = readRows(select);
    const items = rows.filter((r) => r.option);
    const panel = document.createElement('div');
    panel.className = 'sel-menu';
    panel.setAttribute('role', 'listbox');
    panel.dir = isRtl() ? 'rtl' : 'ltr';

    let search = null;
    if (items.length >= SEARCH_FROM) {
        search = document.createElement('input');
        search.type = 'search';
        search.className = 'sel-search';
        search.autocomplete = 'off';
        search.placeholder = document.documentElement.lang === 'ar' ? 'بحث...' : 'Search...';
        search.setAttribute('aria-label', search.placeholder);
        panel.appendChild(search);
    }
    const list = document.createElement('div');
    list.className = 'sel-list';
    panel.appendChild(list);

    for (const r of rows) {
        const el = document.createElement('div');
        if (r.heading !== undefined) {
            el.className = 'sel-group';
            el.textContent = r.heading;
        } else {
            el.className = 'sel-opt';
            el.setAttribute('role', 'option');
            const text = document.createElement('span');
            text.className = 'sel-opt-text';
            text.textContent = r.label === '' ? ' ' : r.label;
            el.appendChild(text);
            if (r.option.selected) {
                el.classList.add('is-selected');
                el.setAttribute('aria-selected', 'true');
                el.insertAdjacentHTML('beforeend', `<span class="sel-check">${CHECK}</span>`);
            }
            if (r.disabled) el.setAttribute('aria-disabled', 'true');
            r.el = el;
            r.text = norm(r.label);
        }
        list.appendChild(el);
    }

    document.body.appendChild(panel);
    state = { select, panel, list, rows, items, search, active: -1, typed: '', typedAt: 0 };
    select.setAttribute('aria-expanded', 'true');

    place();
    const current = items.findIndex((r) => r.option.selected && !r.disabled);
    setActive(current >= 0 ? current : items.findIndex((r) => !r.disabled), true);
    search?.focus({ preventScroll: true });
}

function place() {
    if (!state) return;
    const { select, panel, list } = state;
    const r = select.getBoundingClientRect();
    const vw = document.documentElement.clientWidth;
    const vh = window.innerHeight;
    const gap = 6;

    panel.style.maxHeight = '';
    panel.style.minWidth = `${Math.max(r.width, 176)}px`;
    panel.style.maxWidth = `${Math.min(vw - 16, 460)}px`;
    panel.style.left = '0px';
    panel.style.top = '0px';

    const w = panel.offsetWidth;
    const natural = panel.offsetHeight;
    const below = vh - r.bottom - gap - 8;
    const above = r.top - gap - 8;
    const up = natural > below && above > below;
    const room = Math.max(140, up ? above : below);
    const h = Math.min(natural, room, 340);

    panel.style.maxHeight = `${room > 340 ? 340 : room}px`;
    list.style.maxHeight = `${(room > 340 ? 340 : room) - (state.search ? 52 : 0)}px`;
    panel.classList.toggle('is-up', up);

    let left = isRtl() ? r.right - w : r.left;
    left = Math.max(8, Math.min(left, vw - w - 8));
    panel.style.left = `${left}px`;
    panel.style.top = `${up ? r.top - gap - h : r.bottom + gap}px`;
    panel.style.transformOrigin = `${isRtl() ? 'right' : 'left'} ${up ? 'bottom' : 'top'}`;
}

function visible() {
    return state.items.filter((r) => !r.el.hidden && r.el.getAttribute('aria-disabled') !== 'true');
}

function setActive(index, instant) {
    if (!state) return;
    state.items.forEach((r) => r.el.classList.remove('is-active'));
    const row = state.items[index];
    state.active = index;
    if (!row) return;
    row.el.classList.add('is-active');
    row.el.scrollIntoView({ block: 'nearest', behavior: instant ? 'instant' : 'auto' });
}

function move(step) {
    const vis = visible();
    if (!vis.length) return;
    const at = vis.indexOf(state.items[state.active]);
    const next = at === -1 ? (step > 0 ? 0 : vis.length - 1) : Math.max(0, Math.min(vis.length - 1, at + step));
    setActive(state.items.indexOf(vis[next]));
}

function choose(row) {
    if (!state || !row || row.disabled) return;
    const { select } = state;
    const changed = select.value !== row.option.value;
    close();
    if (changed) {
        select.value = row.option.value;
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }
}

function close(refocus = true) {
    if (!state) return;
    const { select, panel } = state;
    state = null;
    select.removeAttribute('aria-expanded');
    panel.remove();
    if (refocus && document.activeElement !== select) select.focus({ preventScroll: true });
}

function filter() {
    const q = norm(state.search.value);
    let any = false;
    for (const r of state.rows) if (r.option) {
        r.el.hidden = q !== '' && !r.text.includes(q);
        any = any || !r.el.hidden;
    }
    // hide group headings with nothing visible under them
    state.list.querySelectorAll('.sel-group').forEach((g) => {
        let n = g.nextElementSibling, shown = false;
        while (n && !n.classList.contains('sel-group')) { if (!n.hidden && n.classList.contains('sel-opt')) shown = true; n = n.nextElementSibling; }
        g.hidden = !shown;
    });
    state.list.classList.toggle('is-empty', !any);
    const first = visible()[0];
    setActive(first ? state.items.indexOf(first) : -1, true);
}

// Open on click (instead of the native list).
document.addEventListener('mousedown', (e) => {
    const select = e.target instanceof Element ? e.target.closest('select') : null;
    if (select && enhanceable(select)) {
        if (e.button !== 0) return;
        e.preventDefault();
        select.focus({ preventScroll: true });
        select.disabled || open(select);
        return;
    }
    if (state && !state.panel.contains(e.target)) close(false);
}, true);

// Keyboard: open from the select, and drive the panel while it is open.
document.addEventListener('keydown', (e) => {
    if (state) {
        const typing = e.target === state.search;
        switch (e.key) {
            case 'Escape': e.preventDefault(); e.stopPropagation(); return close();
            case 'Tab': return close(false);
            case 'ArrowDown': e.preventDefault(); return move(1);
            case 'ArrowUp': e.preventDefault(); return move(-1);
            case 'PageDown': e.preventDefault(); return move(8);
            case 'PageUp': e.preventDefault(); return move(-8);
            case 'Home': if (!typing) { e.preventDefault(); move(-1e3); } return;
            case 'End': if (!typing) { e.preventDefault(); move(1e3); } return;
            case 'Enter': e.preventDefault(); e.stopPropagation(); return choose(state.items[state.active]);
            case ' ':
                if (!typing) { e.preventDefault(); return choose(state.items[state.active]); }
                return;
        }
        // type-ahead on lists without a search box
        if (!state.search && e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
            const now = Date.now();
            state.typed = now - state.typedAt > 700 ? e.key : state.typed + e.key;
            state.typedAt = now;
            const q = norm(state.typed);
            const hit = visible().find((r) => r.text.startsWith(q));
            if (hit) setActive(state.items.indexOf(hit));
        }
        return;
    }
    const select = e.target;
    if (!(select instanceof HTMLSelectElement) || !enhanceable(select) || select.disabled) return;
    if (e.key === ' ' || e.key === 'Enter' || ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && e.altKey)) {
        e.preventDefault();
        open(select);
    }
}, true);

document.addEventListener('input', (e) => { if (state && e.target === state.search) filter(); }, true);

document.addEventListener('click', (e) => {
    if (!state) return;
    const el = e.target instanceof Element ? e.target.closest('.sel-opt') : null;
    if (el && state.panel.contains(el)) choose(state.items.find((r) => r.el === el));
}, true);

document.addEventListener('mousemove', (e) => {
    if (!state || !(e.target instanceof Element)) return;
    const el = e.target.closest('.sel-opt');
    if (!el || el.getAttribute('aria-disabled') === 'true') return;
    const i = state.items.findIndex((r) => r.el === el);
    if (i !== state.active) setActive(i, true);
});

window.addEventListener('resize', () => close(false));
window.addEventListener('scroll', (e) => { if (state && !state.panel.contains(e.target)) close(false); }, true);
window.addEventListener('blur', () => close(false));
// Livewire/Turbo-style navigation or the select vanishing from the page.
new MutationObserver(() => { if (state && !state.select.isConnected) close(false); })
    .observe(document.body, { childList: true, subtree: true });
