// Replaces the browser's ugly confirm() box used by every wire:confirm="..." button with a styled
// dialog. The icon and its animation follow the kind of action: danger (delete), warning (cancel,
// close, clear), success (approve, receive, complete) or info (everything else).
//
// Livewire calls confirm() synchronously, so we cannot make it wait for a custom dialog. Instead we
// catch the click first (capture phase), show our dialog, and once the person agrees we click the
// same element again while confirm() is switched to "yes" for that one synchronous click.
//
// Override the detected kind with data-confirm="danger|warning|success|info" on the element.

const ar = () => document.documentElement.lang === 'ar';

const TEXT = {
    danger: { ar: 'تأكيد الإجراء', en: 'Please confirm' },
    warning: { ar: 'تنبيه', en: 'Heads up' },
    success: { ar: 'تأكيد الإجراء', en: 'Please confirm' },
    info: { ar: 'تأكيد الإجراء', en: 'Please confirm' },
};
const LABEL = {
    confirm: { ar: 'تأكيد', en: 'Confirm' },
    cancel: { ar: 'تراجع', en: 'Go back' },
    fallback: { ar: 'هل أنت متأكد؟', en: 'Are you sure?' },
};
const t = (o) => (ar() ? o.ar : o.en);

const ICONS = {
    danger: `<svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <g class="dlg-trash-lid"><path d="M10 14h28"/><path d="M19 14v-3a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v3"/></g>
        <g class="dlg-trash-body"><path d="M13 14l1.6 24a3 3 0 0 0 3 2.8h12.8a3 3 0 0 0 3-2.8L35 14"/><path d="M21 21v12M27 21v12"/></g></svg>`,
    warning: `<svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <g class="dlg-warn-body"><path d="M24 6.5 4.6 40a2.6 2.6 0 0 0 2.2 3.9h34.4a2.6 2.6 0 0 0 2.2-3.9z"/><path d="M24 18v12"/><path class="dlg-warn-dot" d="M24 36.5v.2"/></g></svg>`,
    success: `<svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle class="dlg-ok-ring" cx="24" cy="24" r="18"/><path class="dlg-ok-tick" d="M15.5 24.5l6 6 11-12.5"/></svg>`,
    info: `<svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="24" cy="24" r="18"/><g class="dlg-q"><path d="M18.5 19.5a5.6 5.6 0 0 1 10.9 1.6c0 3.7-5.4 4.6-5.4 8"/><path d="M24 35.2v.2"/></g></svg>`,
};

/** Work out what sort of action the button does, from its classes, its Livewire method and an optional override. */
function kindOf(el) {
    const forced = el.dataset.confirm;
    if (forced && ICONS[forced]) return forced;
    const hint = `${el.className} ${el.getAttribute('wire:click') || ''} ${el.getAttribute('wire:submit') || ''}`.toLowerCase();
    if (/btn-danger|rose-|delet|remov|revoke|void|spam|destroy/.test(hint)) return 'danger';
    if (/btn-success|approv|receiv|complet|confirm|publish|post|pay|import|finish|accept/.test(hint)) return 'success';
    if (/cancel|clear|reopen|close|toggle|deactiv|reset|newsale|dispatch/.test(hint)) return 'warning';
    return 'info';
}

/** Short label for the confirm button: the text of the button that was pressed, when it is short enough. */
function actionLabel(el) {
    const txt = (el.textContent || '').replace(/\s+/g, ' ').trim();
    return txt && txt.length <= 28 ? txt : t(LABEL.confirm);
}

let root = null;
let pending = null;

function build() {
    root = document.createElement('div');
    root.className = 'dlg-root';
    root.hidden = true;
    root.innerHTML = `
        <div class="dlg-backdrop" data-dlg-cancel></div>
        <div class="dlg-card" role="alertdialog" aria-modal="true" aria-labelledby="dlg-title" aria-describedby="dlg-msg">
            <div class="dlg-icon"><span class="dlg-ring"></span><span class="dlg-glyph"></span></div>
            <h2 id="dlg-title" class="dlg-title"></h2>
            <p id="dlg-msg" class="dlg-msg"></p>
            <div class="dlg-actions">
                <button type="button" class="dlg-btn dlg-btn-cancel" data-dlg-cancel></button>
                <button type="button" class="dlg-btn dlg-btn-ok" data-dlg-ok></button>
            </div>
        </div>`;
    document.body.appendChild(root);
    root.addEventListener('click', (e) => {
        if (e.target.closest('[data-dlg-ok]')) close(true);
        else if (e.target.closest('[data-dlg-cancel]')) close(false);
    });
    root.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(false); }
        if (e.key === 'Tab') {
            const btns = [...root.querySelectorAll('button')];
            const i = btns.indexOf(document.activeElement);
            e.preventDefault();
            btns[(i + (e.shiftKey ? -1 : 1) + btns.length) % btns.length].focus();
        }
    });
}

function open(el, message) {
    if (!root) build();
    const kind = kindOf(el);
    root.dataset.kind = kind;
    root.querySelector('.dlg-glyph').innerHTML = ICONS[kind];
    root.querySelector('.dlg-title').textContent = t(TEXT[kind]);
    root.querySelector('.dlg-msg').textContent = message || t(LABEL.fallback);
    root.querySelector('[data-dlg-ok]').textContent = actionLabel(el);
    root.querySelector('.dlg-btn-cancel').textContent = t(LABEL.cancel);
    root.classList.remove('dlg-leave');
    root.hidden = false;
    // restart the entrance animations each time
    void root.offsetWidth;
    root.classList.add('dlg-open');
    document.body.classList.add('dlg-lock');
    // Destructive actions start on "go back" so a stray Enter cannot delete something.
    root.querySelector(kind === 'danger' ? '.dlg-btn-cancel' : '[data-dlg-ok]').focus();
}

function close(ok) {
    if (!pending) return;
    const { el, submit, opener } = pending;
    pending = null;
    root.classList.add('dlg-leave');
    root.classList.remove('dlg-open');
    document.body.classList.remove('dlg-lock');
    setTimeout(() => { root.hidden = true; root.classList.remove('dlg-leave'); }, 160);
    if (!ok) { opener?.focus?.(); return; }
    run(el, submit);
}

/** Repeat the action with the native confirm() answering "yes", so Livewire carries on as normal. */
function run(el, submit) {
    const native = window.confirm;
    window.confirm = () => true;
    bypass = true;
    try {
        if (submit && el.requestSubmit) el.requestSubmit();
        else el.click();
    } finally {
        bypass = false;
        window.confirm = native;
    }
}

let bypass = false;

function intercept(e, submit) {
    if (bypass || !e.target?.closest) return;
    const el = e.target.closest('[wire\\:confirm]');
    if (!el || el.disabled) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    if (pending) return;
    pending = { el, submit, opener: document.activeElement };
    open(el, el.getAttribute('wire:confirm'));
}

document.addEventListener('click', (e) => intercept(e, false), true);
document.addEventListener('submit', (e) => intercept(e, true), true);
