import '../css/app.css';

const STORAGE_KEY = 'eli-theme';

function resolveTheme(pref) {
    if (pref === 'system') {
        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
    return ['light', 'dark', 'signature'].includes(pref) ? pref : 'light';
}

function applyTheme(pref, persist = true) {
    const resolved = resolveTheme(pref);
    document.documentElement.setAttribute('data-theme', resolved);
    document.documentElement.setAttribute('data-theme-pref', pref);
    if (persist) {
        try { localStorage.setItem(STORAGE_KEY, pref); } catch (e) {}
        document.cookie = `eli_theme=${pref}; path=/; max-age=31536000; SameSite=Lax`;
    }
    document.querySelectorAll('[data-theme-option]').forEach((el) => {
        el.classList.toggle('chip-active', el.dataset.themeOption === pref);
    });
}

window.eliTheme = {
    get() {
        try { return localStorage.getItem(STORAGE_KEY) || 'system'; } catch (e) { return 'system'; }
    },
    set(pref) {
        applyTheme(pref);
        window.dispatchEvent(new CustomEvent('eli-theme-changed', { detail: pref }));
    },
};

applyTheme(window.eliTheme.get(), false);

window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
    if (window.eliTheme.get() === 'system') applyTheme('system', false);
});

// Toast helper
window.eliToast = function (message, type = 'info') {
    const wrap = document.getElementById('eli-toasts');
    if (!wrap || !message) return;
    const el = document.createElement('div');
    el.className = 'toast ' + (type === 'error' ? 'toast-error' : type === 'success' ? 'toast-success' : '');
    el.setAttribute('role', 'status');
    el.textContent = message;
    wrap.appendChild(el);
    setTimeout(() => {
        el.style.transition = 'opacity .3s ease, transform .3s ease';
        el.style.opacity = '0';
        el.style.transform = 'translateY(8px)';
        setTimeout(() => el.remove(), 320);
    }, 3800);
};

// Reveal on scroll
function initReveal() {
    const items = document.querySelectorAll('.reveal:not(.in)');
    if (!items.length) return;
    if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        items.forEach((el) => el.classList.add('in'));
        return;
    }
    const io = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('in');
                io.unobserve(entry.target);
            }
        });
    }, { threshold: 0.08, rootMargin: '0px 0px -40px 0px' });
    items.forEach((el) => io.observe(el));
}

document.addEventListener('DOMContentLoaded', () => {
    initReveal();
    const header = document.querySelector('.site-header');
    if (header) {
        const onScroll = () => header.classList.toggle('scrolled', window.scrollY > 12);
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
    }
});
document.addEventListener('livewire:navigated', initReveal);

// Alpine global UI store
document.addEventListener('alpine:init', () => {
    window.Alpine.store('ui', {
        cartOpen: false,
        menuOpen: false,
        searchOpen: false,
        themeOpen: false,
        openCart() { this.cartOpen = true; this.menuOpen = false; },
        closeCart() { this.cartOpen = false; },
        openMenu() { this.menuOpen = true; },
        closeMenu() { this.menuOpen = false; },
        openSearch() { this.searchOpen = true; },
        closeSearch() { this.searchOpen = false; },
    });
});

// Livewire events: toasts & cart drawer
document.addEventListener('livewire:init', () => {
    if (!window.Livewire) return;
    window.Livewire.on('toast', (payload) => {
        const data = Array.isArray(payload) ? payload[0] : payload;
        if (data) window.eliToast(data.message, data.type || 'info');
    });
    window.Livewire.on('open-cart', () => {
        if (window.Alpine && window.Alpine.store('ui')) window.Alpine.store('ui').openCart();
    });
    window.Livewire.on('close-cart', () => {
        if (window.Alpine && window.Alpine.store('ui')) window.Alpine.store('ui').closeCart();
    });
});

// PWA service worker
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

// Install prompt
let deferredPrompt = null;
window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredPrompt = event;
    const btns = document.querySelectorAll('[data-pwa-install]');
    btns.forEach((b) => { b.hidden = false; });
});
window.eliInstallPwa = async function () {
    if (!deferredPrompt) {
        window.eliToast('برای نصب، از منوی مرورگر گزینه «افزودن به صفحه اصلی» را انتخاب کنید.', 'info');
        return;
    }
    deferredPrompt.prompt();
    await deferredPrompt.userChoice;
    deferredPrompt = null;
};
