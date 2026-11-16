import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';

Alpine.plugin(collapse);

// Majors picked for comparison are remembered in this browser only.
Alpine.store('compare', {
    ids: [],
    max: 3,
    init() {
        try { this.ids = JSON.parse(localStorage.getItem('masari.compare') || '[]').filter(Number.isInteger).slice(0, this.max); } catch { this.ids = []; }
    },
    has(id) { return this.ids.includes(id); },
    full() { return this.ids.length >= this.max; },
    toggle(id) {
        if (this.has(id)) this.ids = this.ids.filter((x) => x !== id);
        else if (!this.full()) this.ids = [...this.ids, id];
        this.save();
    },
    set(ids) { this.ids = ids.slice(0, this.max); this.save(); },
    save() { try { localStorage.setItem('masari.compare', JSON.stringify(this.ids)); } catch { /* storage unavailable */ } },
    url(base) { return base + (this.ids.length ? '?ids=' + this.ids.join(',') : ''); },
});

// Background theme, remembered in this browser. The <head> script applies it before first paint.
Alpine.store('theme', {
    list: ['masari', 'chalk', 'sand', 'mint', 'sky', 'rose', 'night', 'dusk'],
    current: document.documentElement.dataset.theme || 'masari',
    set(name) {
        this.current = name;
        document.documentElement.dataset.theme = name;
        try { localStorage.setItem('masari.theme', name); } catch { /* storage unavailable */ }
    },
});

// Install to the home screen. The button only appears when the browser offers installation.
Alpine.store('install', {
    prompt: null,
    async run() { if (!this.prompt) return; this.prompt.prompt(); await this.prompt.userChoice.catch(() => {}); this.prompt = null; },
});
window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); Alpine.store('install').prompt = e; });
window.addEventListener('appinstalled', () => { Alpine.store('install').prompt = null; });
if ('serviceWorker' in navigator) window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));

// Sticker behaviour, after the peel and drag interactions of Stick It Up (MIT, Samiran De).
Alpine.data('sticker', ({ rotate = 0, drag = true } = {}) => ({
    x: 0, y: 0, tiltX: 0, tiltY: 0, dragging: false, pop: false, grab: null,
    get style() {
        const lift = this.dragging ? 1.12 : 1;
        return `translate(${this.x}px, ${this.y}px) perspective(500px) rotateX(${this.tiltX}deg) rotateY(${this.tiltY}deg) rotate(${rotate}deg) scale(${lift})`;
    },
    down(e) {
        if (!drag) return;
        this.dragging = true;
        this.grab = { x: e.clientX - this.x, y: e.clientY - this.y };
        try { this.$el.setPointerCapture(e.pointerId); } catch { /* pointer already gone */ }
    },
    move(e) {
        if (this.dragging) {
            this.x = e.clientX - this.grab.x;
            this.y = e.clientY - this.grab.y;
            return;
        }
        if (e.pointerType === 'touch') return;
        const r = this.$el.getBoundingClientRect();
        this.tiltY = ((e.clientX - r.left) / r.width - 0.5) * 28;
        this.tiltX = (0.5 - (e.clientY - r.top) / r.height) * 28;
    },
    up(e) {
        if (!this.dragging) { this.bounce(); return; }
        this.dragging = false;
        try { this.$el.releasePointerCapture(e.pointerId); } catch { /* pointer already gone */ }
        this.bounce();
    },
    leave() { if (!this.dragging) { this.tiltX = 0; this.tiltY = 0; } },
    home() { this.x = 0; this.y = 0; this.bounce(); },
    bounce() { this.pop = false; requestAnimationFrame(() => { this.pop = true; setTimeout(() => { this.pop = false; }, 460); }); },
}));

// Chat with the Masari assistant. The server keeps the conversation in the session.
// The mascot stays where it is: it does not roam, gesture or follow the pointer.
Alpine.data('assistant', ({ url, clearUrl, csrf, history }) => ({
    open: false, busy: false, error: false, input: '', last: '', messages: history || [],
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },

    show() { this.open = true; this.scroll(); this.$nextTick(() => this.$refs.input?.focus()); },
    async send(text) {
        const message = (text ?? this.input).trim();
        if (!message || this.busy) return;
        this.input = ''; this.error = false; this.last = message; this.busy = true;
        this.messages.push({ role: 'user', text: message });
        this.scroll();
        try {
            const res = await fetch(url, { method: 'POST', headers: this.headers, body: JSON.stringify({ message }) });
            if (!res.ok) throw new Error(res.status);
            this.messages.push(await res.json());
        } catch {
            this.messages.pop();
            this.error = true;
        } finally {
            this.busy = false;
            this.scroll();
        }
    },
    retry() { this.send(this.last); },
    reset() { this.messages = []; this.error = false; fetch(clearUrl, { method: 'DELETE', headers: this.headers }).catch(() => {}); },
    scroll() { this.$nextTick(() => { const log = this.$refs.log; if (log) log.scrollTop = log.scrollHeight; }); },
}));

// Progress that survives a language switch (which reloads the page): chosen state is kept in this
// tab's session storage and restored on load. `masariKeep` is for Alpine state, `data-keep` on a
// form is for plain inputs. Both are cleared when the form is submitted.
const keepStore = {
    read(key) { try { return JSON.parse(sessionStorage.getItem('masari.keep.' + key) || 'null'); } catch { return null; } },
    write(key, value) { try { sessionStorage.setItem('masari.keep.' + key, JSON.stringify(value)); } catch { /* storage unavailable */ } },
    clear(key) { try { sessionStorage.removeItem('masari.keep.' + key); } catch { /* storage unavailable */ } },
};
window.masariKeep = (ctx, key, props) => {
    const saved = keepStore.read(key);
    if (saved) props.forEach((p) => { if (saved[p] !== undefined) ctx[p] = saved[p]; });
    const save = () => keepStore.write(key, Object.fromEntries(props.map((p) => [p, ctx[p]])));
    props.forEach((p) => ctx.$watch(p, save));
    ctx.$el.addEventListener('submit', () => keepStore.clear(key));
};
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-keep]').forEach((form) => {
        const key = 'form.' + form.dataset.keep;
        const plain = () => [...form.elements].filter((el) => el.name && !el.name.startsWith('_') && el.type !== 'hidden' && !el.hasAttribute('x-model') && !el.hasAttribute(':checked'));
        const saved = keepStore.read(key);
        if (saved) plain().forEach((el) => {
            if (!(el.name in saved)) return;
            if (el.type === 'checkbox' || el.type === 'radio') el.checked = [].concat(saved[el.name]).includes(el.value);
            else el.value = saved[el.name];
        });
        const save = () => {
            const out = {};
            plain().forEach((el) => {
                if (el.type === 'checkbox') { out[el.name] = out[el.name] || []; if (el.checked) out[el.name].push(el.value); }
                else if (el.type === 'radio') { if (el.checked) out[el.name] = el.value; else if (!(el.name in out)) out[el.name] = []; }
                else out[el.name] = el.value;
            });
            keepStore.write(key, out);
        };
        form.addEventListener('input', save);
        form.addEventListener('change', save);
        form.addEventListener('submit', () => keepStore.clear(key));
    });
});

// Case- and diacritic-insensitive match used by the live search fields.
window.masariMatch = (haystack, needle) => {
    const norm = (s) => (s || '').toString().toLowerCase().normalize('NFKD').replace(/[ً-ْ̀-ͯ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي');
    return norm(haystack).includes(norm(needle).trim());
};

window.Alpine = Alpine;
Alpine.start();
