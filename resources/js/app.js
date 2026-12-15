import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';

Alpine.plugin(collapse);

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

// Install to the home screen. Where the browser offers installation, the button opens its prompt;
// elsewhere (Safari, or a browser that has not offered it yet) it shows how to add Masari by hand.
Alpine.store('install', {
    prompt: null,
    help: false,
    installed: matchMedia('(display-mode: standalone)').matches || navigator.standalone === true,
    async run() {
        if (!this.prompt) { this.help = !this.help; return; }
        this.prompt.prompt(); await this.prompt.userChoice.catch(() => {}); this.prompt = null;
    },
});
window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); Alpine.store('install').prompt = e; });
window.addEventListener('appinstalled', () => { Object.assign(Alpine.store('install'), { prompt: null, help: false, installed: true }); });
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
Alpine.data('companion', ({ url, askUrl, clearUrl, csrf, first, history, start, name, renameUrl, pet, petUrl, reportUrl, skipped, none, back, unavailable }) => ({
    q: first, thread: history.length ? [...history] : [first], picked: [], input: '', busy: false, error: '', failed: null, name, draft: name, renameUrl, naming: false, pet, choosing: !pet,
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },

    init() {
        // A question that is waiting for an answer is shown again if the thread does not end with it.
        // Masari's greeting is not repeated at the end of a conversation; its choices sit under the bar.
        if (history.length && first.key && history.at(-1).text !== first.text) this.thread.push(first);
        this.scroll(false);
        if (!start) return;
        window.history.replaceState(null, '', window.location.pathname);
        if (start.q) { this.input = start.q; this.submit(); }
        else this.choose({ label: start.label || '', value: start.value, answer: start.answer });
    },
    typed() { return ['number', 'text', 'scale'].includes(this.q.type); },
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
    // A request that fails keeps what the student said on screen and can be sent again with Retry.
    // An answer the server turns down (422) is the student's to change, so it is taken back instead.
    async post(to, body, moves = true) {
        this.busy = true; this.error = ''; this.failed = null;
        try {
            const res = await fetch(to, { method: 'POST', headers: this.headers, body: JSON.stringify(body) });
            const reply = await res.json().catch(() => ({}));
            if (res.status === 422) { this.thread.pop(); this.error = reply.message || unavailable; return; }
            if (!res.ok) throw new Error(reply.message || unavailable);
            this.thread.push(reply);
            if (moves) { this.q = reply; this.picked = []; }
            // A typed question leaves the earlier tap-to-answer options behind, so they are cleared;
            // an interest question still waiting for its answer is kept.
            else if (!this.q.key) this.q = { options: [] };
        } catch (e) {
            this.error = e.message === 'Failed to fetch' ? unavailable : (e.message || unavailable);
            this.failed = { to, body, moves };
        } finally {
            this.busy = false;
            this.scroll();
        }
    },
    // The student flags a reply as wrong; an administrator sees that reply and the question before it.
    async report(m) {
        const res = await fetch(`${reportUrl}/${m.id}/report`, { method: 'POST', headers: this.headers });
        if (res.ok) m.reported = true;
    },
    // Choosing a companion reloads the page, so its face changes everywhere at once.
    async pick(key) {
        const res = await fetch(petUrl, { method: 'PUT', headers: this.headers, body: JSON.stringify({ pet: key }) });
        if (res.ok) window.location.reload();
    },
    // The student gives the companion a name of their own.
    async rename() {
        const res = await fetch(renameUrl, { method: 'PUT', headers: this.headers, body: JSON.stringify({ name: this.draft }) });
        if (res.ok) { this.name = this.draft = (await res.json()).name; this.naming = false; }
    },
    retry() { if (this.failed) this.post(this.failed.to, this.failed.body, this.failed.moves); },
    // A conversation opens at its latest message; new messages glide into view.
    scroll(smooth = true) { this.$nextTick(() => { const log = this.$refs.log; if (log) log.scrollTo({ top: log.scrollHeight, behavior: !smooth || matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); }); },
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

// Masari's replies in the chat: plain text with light formatting turned into safe HTML. Everything is
// escaped first, then blank lines make paragraphs, "- ", "• " or "1. " lines make lists, **text** is bold, *text* is italic,
// `text` is code and ``` fences make a code block. Nothing else in the text can become markup.
window.masariFormat = (text) => {
    const esc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const inline = (s) => esc(s).replace(/`([^`\n]+)`/g, '<code>$1</code>').replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>').replace(/(^|[^*\w])\*([^*\s][^*\n]*?)\*(?![*\w])/g, '$1<em>$2</em>');
    const out = [];
    let para = [], list = null, code = null;
    const flushPara = () => { if (para.length) out.push('<p>' + para.map(inline).join('<br>') + '</p>'); para = []; };
    const flushList = () => { if (list) out.push(`<${list.tag}${list.tag === 'ol' && list.start > 1 ? ` start="${list.start}"` : ''}>` + list.items.map((i) => '<li>' + inline(i) + '</li>').join('') + `</${list.tag}>`); list = null; };
    for (const line of String(text ?? '').replace(/\r/g, '').split('\n')) {
        if (code) {
            if (/^\s*```/.test(line)) { out.push('<pre><code>' + esc(code.join('\n')) + '</code></pre>'); code = null; } else code.push(line);
            continue;
        }
        if (/^\s*```/.test(line)) { flushPara(); flushList(); code = []; continue; }
        const bullet = line.match(/^\s*(?:[-*•])\s+(.*)$/);
        const number = line.match(/^\s*(\d+)[.)]\s+(.*)$/);
        if (bullet || number) {
            const tag = bullet ? 'ul' : 'ol';
            flushPara();
            if (list && list.tag !== tag) flushList();
            // A numbered list keeps its own first number, so steps split by blank lines still read 1, 2, 3.
            list = list || { tag, items: [], start: number ? Number(number[1]) : 1 };
            list.items.push(bullet ? bullet[1] : number[2]);
        } else if (!line.trim()) { flushPara(); flushList(); }
        else { flushList(); para.push(line.replace(/^\s*#{1,6}\s+/, '')); }
    }
    if (code) out.push('<pre><code>' + esc(code.join('\n')) + '</code></pre>');
    flushPara(); flushList();
    return out.join('');
};

window.Alpine = Alpine;
// Back to the chat: a page opened from a link in the chat offers a way back to that conversation.
// The chat's address is kept for this tab until the student returns to the chat or closes the button.
const CHAT_KEY = 'masari.backToChat';
const isChatPage = (path) => /^\/chat(\/\d+)?\/?$/.test(path);
document.addEventListener('click', (e) => {
    const a = e.target.closest('a[href]');
    if (!a || !isChatPage(location.pathname) || a.target === '_blank') return;
    const url = new URL(a.href, location.href);
    // The chat history page has its own way back, so it does not need the floating button.
    if (url.origin === location.origin && !isChatPage(url.pathname) && url.pathname !== '/chat/history') sessionStorage.setItem(CHAT_KEY, location.pathname);
});
Alpine.data('backToChat', () => ({
    url: null,
    init() {
        if (isChatPage(location.pathname)) { sessionStorage.removeItem(CHAT_KEY); return; }
        this.url = sessionStorage.getItem(CHAT_KEY);
    },
    close() { sessionStorage.removeItem(CHAT_KEY); this.url = null; },
}));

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

// Feedback for every form: once it is sent, its button shows it is working and cannot be pressed
// twice. A form that was stopped (a declined confirmation, a browser validation message) is left alone.
document.addEventListener('submit', (e) => {
    setTimeout(() => {
        if (e.defaultPrevented) return;
        e.target.querySelectorAll('button:not([type="button"])').forEach((b) => { b.setAttribute('aria-busy', 'true'); b.disabled = true; });
    }, 0);
});
// Coming back with the browser's Back button restores the page as it was left: make its buttons usable again.
window.addEventListener('pageshow', () => document.querySelectorAll('button[aria-busy="true"]').forEach((b) => { b.removeAttribute('aria-busy'); b.disabled = false; }));

// A shortcut for people who know the site: "/" puts the cursor in the page's search box.
document.addEventListener('keydown', (e) => {
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey || /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName || '')) return;
    const search = document.querySelector('input[type="search"]');
    if (search) { e.preventDefault(); search.focus(); }
});
