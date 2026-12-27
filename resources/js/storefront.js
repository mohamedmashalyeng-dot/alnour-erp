// Public website: tiny vanilla helpers (no Livewire/Alpine on public pages).
import './select-menu';

// Home hero offer: real-time 3D sunglasses thrown into the hero card, where they stay. three.js is only downloaded on the
// home page when WebGL is available; otherwise the hero keeps its normal artwork.
const campaign = document.querySelector('[data-campaign]');
if (campaign) {
    const canvasOk = (() => { try { return !!document.createElement('canvas').getContext('webgl2'); } catch { return false; } })();
    if (canvasOk) {
        const stage = campaign.querySelector('[data-campaign-stage]');
        const start = () => import('./glasses3d.js').then(({ mount }) => mount(stage, {
            left: campaign.dataset.left, right: campaign.dataset.right,
            reducedMotion: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
            target: campaign.querySelector('[data-hero-target]'),
        })).catch(() => {});
        // start loading as the banner approaches the viewport
        const io = new IntersectionObserver(([e]) => { if (e.isIntersecting) { io.disconnect(); start(); } }, { rootMargin: '300px' });
        io.observe(campaign);
    }
}

// Mobile menu
const toggle = document.querySelector('[data-menu-toggle]');
const menu = document.querySelector('[data-menu]');
toggle?.addEventListener('click', () => {
    const open = menu.classList.toggle('hidden') === false;
    toggle.setAttribute('aria-expanded', String(open));
});
menu?.querySelectorAll('a').forEach((a) => a.addEventListener('click', () => {
    menu.classList.add('hidden');
    toggle?.setAttribute('aria-expanded', 'false');
}));

// Product gallery
document.querySelectorAll('[data-gallery]').forEach((gallery) => {
    const main = gallery.querySelector('[data-gallery-main]');
    gallery.querySelectorAll('[data-gallery-thumb]').forEach((thumb) => {
        thumb.addEventListener('click', () => {
            if (main) main.src = thumb.dataset.galleryThumb;
            gallery.querySelectorAll('[data-gallery-thumb]').forEach((t) => {
                t.classList.toggle('ring-brand-500', t === thumb);
                t.classList.toggle('ring-transparent', t !== thumb);
            });
        });
    });
});

// Filters are always open on large screens.
const filters = document.querySelector('[data-filters]');
if (filters && window.matchMedia('(min-width: 1024px)').matches) filters.open = true;

// Filter radios/selects apply immediately on large screens (mobile users press "Apply").
document.querySelectorAll('form[data-autosubmit]').forEach((form) => {
    form.addEventListener('change', (e) => {
        if (window.matchMedia('(min-width: 1024px)').matches && e.target.matches('select, input[type=radio], input[type=checkbox]')) {
            form.submit();
        }
    });
});

// Inquiry form: show only the fields that belong to the chosen type (if the form has a type switch).
document.querySelectorAll('[data-type-form]').forEach((form) => {
    const sync = () => {
        const type = form.querySelector('input[name=type]:checked')?.value;
        form.querySelectorAll('[data-show-for]').forEach((el) => {
            el.hidden = type !== undefined && el.dataset.showFor !== type;
        });
    };
    form.addEventListener('change', sync);
    sync();
});
