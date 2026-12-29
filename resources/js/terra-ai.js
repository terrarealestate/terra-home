// Terra AI panel (resources/views/partials/terra-ai.blade.php).
// The conversation is kept for the browser tab, so it survives moving between pages.
const KEY = 'terra.ai.v1';

export function initTerraAi(bootstrap) {
    const panel = document.querySelector('[data-terra-ai]');
    if (!panel) return;

    const thread = panel.querySelector('[data-ai-thread]');
    const welcome = panel.querySelector('[data-ai-welcome]');
    const form = panel.querySelector('[data-ai-form]');
    const input = form.querySelector('input');
    const offcanvas = bootstrap.Offcanvas.getOrCreateInstance(panel);
    let turns = []; // [{ role: 'user', content }, { role: 'assistant', content, items, links }]
    let busy = false;
    let chat = 0; // goes up on "New conversation", so a late answer isn't added to it

    // Text is always set with textContent: answers contain titles typed by property owners.
    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text) node.textContent = text;
        return node;
    };

    const card = (item) => {
        const a = el('a', 'terra-ai-card');
        a.href = item.url;
        const photo = el('span', 'terra-ai-photo');
        photo.append(el('i', 'bi bi-house'));
        if (item.image) {
            const img = el('img');
            img.src = item.image;
            img.alt = '';
            img.loading = 'lazy';
            img.addEventListener('error', () => img.remove());
            photo.append(img);
        }
        const body = el('span', 'terra-ai-card-body');
        body.append(
            el('small', '', [item.platform, item.condition].filter(Boolean).join(' · ')),
            el('strong', '', item.title),
            el('em', '', item.price),
            el('span', '', [item.location, ...item.meta].filter(Boolean).join(' · ')),
        );
        a.append(photo, body);
        return a;
    };

    const fill = (bubble, turn) => {
        bubble.replaceChildren(el('p', '', turn.content));
        (turn.items || []).forEach((item) => bubble.append(card(item)));
        if (turn.links?.length) {
            const row = el('div', 'terra-ai-links');
            turn.links.forEach((link) => {
                const a = el('a', '', link.label);
                a.href = link.url;
                row.append(a);
            });
            bubble.append(row);
        }
    };

    const addBubble = (role) => {
        welcome.hidden = true;
        const bubble = el('div', `terra-ai-msg is-${role}`);
        thread.append(bubble);
        return bubble;
    };

    const clear = () => {
        thread.querySelectorAll('.terra-ai-msg').forEach((m) => m.remove());
        welcome.hidden = false;
    };

    const save = () => {
        try { sessionStorage.setItem(KEY, JSON.stringify(turns.slice(-20))); } catch { /* private mode */ }
    };

    const ask = async (text) => {
        text = text.trim();
        if (text.length < 2 || busy) return;
        busy = true;
        const current = chat;
        const history = turns.slice(-8).map(({ role, content }) => ({ role, content }));
        input.value = '';
        const question = addBubble('user');
        fill(question, { content: text });
        const answer = addBubble('assistant');
        answer.innerHTML = '<span class="terra-ai-typing" role="status" aria-label="Searching"><i></i><i></i><i></i></span>';
        thread.scrollTop = thread.scrollHeight;

        try {
            const res = await fetch(panel.dataset.endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                },
                body: JSON.stringify({ message: text, history }),
            });
            if (current !== chat) return;
            if (res.status === 429) throw new Error('You are sending messages too fast. Please wait a minute.');
            if (res.status === 419) throw new Error('This page has been open too long. Please refresh it and try again.');
            if (!res.ok) throw new Error('Something went wrong. Please try again.');
            const data = await res.json();
            if (current !== chat) return;
            const turn = { role: 'assistant', content: data.reply, items: data.items, links: data.links };
            fill(answer, turn);
            turns.push({ role: 'user', content: text }, turn);
            save();
        } catch (error) {
            if (current !== chat) return;
            fill(answer, { content: error instanceof TypeError ? 'No connection. Please check your internet and try again.' : error.message });
            answer.classList.add('is-error');
            input.value = text;
        } finally {
            if (current === chat) {
                busy = false;
                thread.scrollTop = question.offsetTop - thread.offsetTop - 12; // show the answer from its start
            }
        }
    };

    const open = (question) => {
        // The phone menu is an offcanvas too: only one can be open at a time.
        const menu = bootstrap.Offcanvas.getInstance('#siteMenu');
        const show = () => { offcanvas.show(); if (question) ask(question); };
        const menuEl = document.getElementById('siteMenu');
        if (menu && menuEl.classList.contains('show')) {
            menuEl.addEventListener('hidden.bs.offcanvas', show, { once: true });
            menu.hide();
        } else {
            show();
        }
    };

    document.addEventListener('click', (e) => {
        if (e.target.closest('[data-ai-open]')) {
            e.preventDefault();
            open();
        }
    });
    panel.addEventListener('shown.bs.offcanvas', () => input.focus());
    form.addEventListener('submit', (e) => { e.preventDefault(); ask(input.value); });
    panel.querySelectorAll('[data-ai-suggest]').forEach((b) => b.addEventListener('click', () => ask(b.textContent)));
    panel.querySelector('[data-ai-reset]').addEventListener('click', () => {
        chat++;
        busy = false;
        turns = [];
        save();
        clear();
        input.value = '';
        input.focus();
    });

    // Bring back this tab's conversation
    try { turns = JSON.parse(sessionStorage.getItem(KEY)) || []; } catch { turns = []; }
    turns.forEach((turn) => fill(addBubble(turn.role), turn));

    // Links from the other platforms: /#ai opens the panel, /#ai=question also asks it.
    const fromHash = () => {
        const match = location.hash.match(/^#ai(?:=(.*))?$/);
        if (!match) return;
        let question = '';
        try { question = decodeURIComponent(match[1] || '').slice(0, 500); } catch { /* badly encoded link */ }
        history.replaceState(null, '', location.pathname + location.search); // a refresh must not ask again
        open(question);
    };
    window.addEventListener('hashchange', fromHash);
    fromHash();
}
