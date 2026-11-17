import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';

Alpine.plugin(collapse);

// Majors picked for comparison last for this visit only and belong to whoever is signed in, so
// a pick never carries over to another account or shows up before anyone has chosen one.
const compareKey = 'masari.compare.' + (document.querySelector('meta[name="masari-user"]')?.content || 'guest');
Alpine.store('compare', {
    ids: [],
    max: 3,
    init() {
        try {
            localStorage.removeItem('masari.compare');   // picks used to be kept for good
            this.ids = JSON.parse(sessionStorage.getItem(compareKey) || '[]').filter(Number.isInteger).slice(0, this.max);
        } catch { this.ids = []; }
    },
    has(id) { return this.ids.includes(id); },
    full() { return this.ids.length >= this.max; },
    toggle(id) {
        if (this.has(id)) this.ids = this.ids.filter((x) => x !== id);
        else if (!this.full()) this.ids = [...this.ids, id];
        this.save();
    },
    set(ids) { this.ids = ids.slice(0, this.max); this.save(); },
    save() { try { sessionStorage.setItem(compareKey, JSON.stringify(this.ids)); } catch { /* storage unavailable */ } },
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

// The companion in the corner of every page. It does not move. A moment after the page loads it
// asks its opening question, once per visit for each kind of opener; tapping it opens the chat page.
Alpine.data('assistant', ({ opener }) => ({
    opener, nudge: false,
    init() {
        const seen = 'masari.opener.' + opener.key;
        try { if (sessionStorage.getItem(seen)) return; sessionStorage.setItem(seen, '1'); } catch { return; }
        setTimeout(() => { this.nudge = true; }, 1200);
    },
}));

// The conversation on the chat page. `q` is what Masari is asking now; `thread` is what has been
// said. Tapped and typed answers go to the server, which replies with the next question or message.
// Typing while it waits for a tap asks a free question. `start` is what the student tapped or typed
// on another page to get here, and is sent as soon as the page opens.
Alpine.data('companion', ({ url, askUrl, clearUrl, csrf, first, history, start, name, renameUrl, pet, petUrl, fileUrl, skipped, none }) => ({
    q: first, thread: history.length ? [...history] : [first], picked: [], input: '', busy: false, error: '', name, draft: name, renameUrl, naming: false, pet, choosing: !pet,
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },

    init() {
        if (history.length && history.at(-1).text !== first.text) this.thread.push(first);
        this.scroll();
        if (!start) return;
        window.history.replaceState(null, '', window.location.pathname);
        if (start.q) { this.input = start.q; this.submit(); }
        else this.choose({ label: start.label || '', value: start.value, answer: start.answer });
    },
    typed() { return this.q.type === 'number' || this.q.type === 'text'; },
    say(text) { this.thread.push({ role: 'user', text }); this.scroll(); },
    choose(o) { if (o.label) this.say(o.label); this.post(url, o.value !== undefined ? { key: this.q.key, value: o.value, label: o.label } : { answer: o.answer, label: o.label }); },
    toggle(value) { this.picked = this.picked.includes(value) ? this.picked.filter((v) => v !== value) : [...this.picked, value]; },
    done() {
        this.say(this.q.options.filter((o) => this.picked.includes(o.value)).map((o) => o.label).join(', ') || none);
        this.post(url, { key: this.q.key, value: this.picked, label: this.thread.at(-1).text });
    },
    skip() { this.say(skipped); this.post(url, { key: this.q.key, value: 'skip', label: skipped }); },
    submit() {
        const text = String(this.input).trim();
        if (!text) return;
        this.input = '';
        this.say(text);
        if (this.typed()) this.post(url, { key: this.q.key, value: text, label: text });
        else this.post(askUrl, { message: text }, false);
    },
    async post(to, body, moves = true) {
        this.busy = true; this.error = '';
        try {
            const res = await fetch(to, { method: 'POST', headers: this.headers, body: JSON.stringify(body) });
            const reply = await res.json();
            if (!res.ok) throw new Error(reply.message || res.status);
            this.thread.push(reply);
            if (moves) { this.q = reply; this.picked = []; }
        } catch (e) {
            this.thread.pop();
            this.error = e.message;
        } finally {
            this.busy = false;
            this.scroll();
        }
    },
    // Choosing a companion reloads the page, so its face changes everywhere at once.
    async pick(key) {
        const res = await fetch(petUrl, { method: 'PUT', headers: this.headers, body: JSON.stringify({ pet: key }) });
        if (res.ok) window.location.reload();
    },
    // A PDF goes to the student's own files; the reply links back to it.
    async upload() {
        const file = this.$refs.file.files[0];
        if (!file) return;
        this.$refs.file.value = '';
        this.say(file.name);
        const form = new FormData();
        form.append('file', file);
        this.busy = true; this.error = '';
        try {
            const res = await fetch(fileUrl, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: form });
            const reply = await res.json();
            if (!res.ok) throw new Error(reply.errors?.file?.[0] || reply.message || res.status);
            this.thread.push(reply);
        } catch (e) {
            this.thread.pop();
            this.error = e.message;
        } finally {
            this.busy = false;
            this.scroll();
        }
    },
    // The student gives the companion a name of their own.
    async rename() {
        const res = await fetch(renameUrl, { method: 'PUT', headers: this.headers, body: JSON.stringify({ name: this.draft }) });
        if (res.ok) { this.name = this.draft = (await res.json()).name; this.naming = false; }
    },
    // A new chat forgets what was said and goes back to Masari's opening line.
    async fresh() {
        await fetch(clearUrl, { method: 'DELETE', headers: this.headers }).catch(() => {});
        this.thread = [first]; this.q = first; this.picked = []; this.error = '';
    },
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

// A thin bar across the top while the next page loads, so a tap always gets an immediate answer.
document.addEventListener('DOMContentLoaded', () => {
    const bar = document.createElement('div');
    bar.className = 'page-bar';
    bar.setAttribute('aria-hidden', 'true');
    document.body.append(bar);
    const start = () => bar.classList.add('is-loading');
    document.addEventListener('click', (e) => {
        const a = e.target.closest('a[href]');
        if (!a || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || a.target === '_blank' || a.hasAttribute('download')) return;
        const url = new URL(a.href, location.href);
        if (url.origin === location.origin && (url.pathname !== location.pathname || url.search !== location.search)) start();
    });
    document.addEventListener('submit', (e) => { if (!e.defaultPrevented && e.target.method !== 'dialog') start(); });
    window.addEventListener('pageshow', () => bar.classList.remove('is-loading'));
});
