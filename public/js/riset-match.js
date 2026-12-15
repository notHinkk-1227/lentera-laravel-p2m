// Riset Match: pencarian terbuka untuk umum, mencari dosen yang cocok diajak berkolaborasi.
(function () {
    const root = document.getElementById('riset-match');
    if (!root) { return; }
    const endpoint = root.dataset.endpoint;
    const profileBase = root.dataset.profileBase;
    const messages = JSON.parse(root.dataset.i18n || '{}');
    // Teks terjemahan dari server; "tunggal|jamak" dipilih menurut angka, ":count" (dan ":matched") diganti angkanya.
    const t = (key, count, matched) => {
        const forms = String(messages[key] || key).split('|');
        const text = forms.length > 1 && count !== 1 ? forms[1] : forms[0];
        const filled = count === undefined ? text : text.replace(':count', count);
        return matched === undefined ? filled : filled.replace(':matched', matched);
    };
    // Warna resmi 17 SDG (PBB), untuk lencana nomor pada pilihan.
    const sdgColors = ['#E5243B', '#DDA63A', '#4C9F38', '#C5192D', '#FF3A21', '#26BDE2', '#FCC30B', '#A21942', '#FD6925',
        '#DD1367', '#FD9D24', '#BF8B2E', '#3F7E44', '#0A97D9', '#56C02B', '#00689D', '#19486A'];
    const $ = (id) => document.getElementById(id);
    const state = { topics: [], all: false };
    let ready = false, timer = null, controller = null;

    const el = (tag, cls, text) => {
        const n = document.createElement(tag);
        if (cls) { n.className = cls; }
        if (text !== undefined) { n.textContent = text; }
        return n;
    };

    function params() {
        const p = new URLSearchParams();
        state.topics.forEach((n) => p.append('sdgs[]', n));
        if ($('rm-q').value.trim()) { p.set('q', $('rm-q').value.trim()); }
        if ($('rm-kind').value) { p.set('kind', $('rm-kind').value); }
        if ($('rm-prodi').value) { p.set('prodi', $('rm-prodi').value); }
        return p;
    }

    function syncChips() {
        root.querySelectorAll('.rm-chip').forEach((b) => b.setAttribute('aria-pressed', String(state.topics.includes(Number(b.dataset.t)))));
        $('rm-count').textContent = t('selected', state.topics.length);
    }

    function load() {
        if (controller) { controller.abort(); }
        controller = new AbortController();
        fetch(endpoint + '?' + params().toString(), { headers: { 'Accept': 'application/json' }, signal: controller.signal })
            .then((r) => { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then((data) => {
                if (!ready) { init(data); ready = true; return load(); }
                render(data);
            })
            .catch((e) => { if (e.name !== 'AbortError') { showMessage(t('loadFailedTitle'), t('loadFailedText')); } });
    }

    function init(data) {
        const box = $('rm-topics');
        box.textContent = '';
        data.topics.forEach((sdg) => {
            const b = el('button', 'rm-chip rm-sdg');
            b.type = 'button'; b.dataset.t = sdg.number; b.setAttribute('aria-pressed', 'false');
            const no = el('span', 'rm-sdg-no', String(sdg.number));
            no.style.background = sdgColors[sdg.number - 1];
            b.appendChild(no);
            b.appendChild(document.createTextNode(sdg.short_name || ('SDG ' + sdg.number)));
            const detail = sdg.lecturers > 0 ? t('lecturers', sdg.lecturers) : t('noWorksYet');
            b.title = 'SDG ' + sdg.number + (sdg.name ? ': ' + sdg.name : '') + ' (' + detail + ')';
            if (sdg.lecturers === 0) { b.disabled = true; }
            box.appendChild(b);
        });
        data.programs.forEach((p) => { const o = el('option', '', p); o.value = p; $('rm-prodi').appendChild(o); });
        state.topics = data.suggested.slice();
        syncChips();
    }

    function showMessage(title, text) {
        const list = $('rm-list');
        list.textContent = '';
        const box = el('div', 'rm-empty');
        box.appendChild(el('strong', '', title));
        box.appendChild(document.createTextNode(text));
        list.appendChild(box);
        $('rm-more').hidden = true;
    }

    // Saran dari keywords artikel; diklik untuk ditambahkan ke isian kata kunci.
    function renderSuggestions(keywords) {
        const list = $('rm-suggest-list');
        list.textContent = '';
        (keywords || []).forEach((k) => {
            const b = el('button', 'rm-suggest', '+ ' + k);
            b.type = 'button'; b.dataset.k = k;
            list.appendChild(b);
        });
        $('rm-suggest').hidden = !list.children.length;
    }

    function render(data) {
        renderSuggestions(data.keyword_suggestions);
        const hasInput = state.topics.length || $('rm-q').value.trim();
        $('rm-title').textContent = hasInput ? t('matched', data.count) : t('recommendation');
        $('rm-note').textContent = hasInput && data.count ? t('sortedByMatch') : '';
        $('rm-explain').hidden = !(hasInput && data.count);
        if (!hasInput) { return showMessage(t('noTopicTitle'), t('noTopicText')); }
        if (!data.count) { return showMessage(t('noMatchTitle'), t('noMatchText')); }

        const rows = state.all ? data.results : data.results.slice(0, 4);
        const list = $('rm-list');
        list.textContent = '';
        rows.forEach((r) => {
            const item = el('div', 'rm-item');

            const head = el('div', 'rm-head');
            if (r.photo) { const img = el('img', 'rm-av'); img.src = r.photo; img.alt = r.name; head.appendChild(img); }
            else { head.appendChild(el('div', 'rm-av', r.initials)); }

            const info = el('div', 'rm-info');
            const top = el('div', 'rm-top');
            const a = el('a', '', r.name); a.href = profileBase + '/' + encodeURIComponent(r.slug);
            top.appendChild(a);
            info.appendChild(top);
            if (r.rank) { info.appendChild(el('div', 'rm-rank', r.rank)); }
            if (r.prodi) { info.appendChild(el('div', 'rm-prodi', r.prodi)); }
            head.appendChild(info);
            item.appendChild(head);
            item.appendChild(el('span', 'rm-score', r.score + '%'));

            const tags = el('div', 'rm-tags');
            if (r.collab) { tags.appendChild(el('span', 'rm-tag prev', t('collaborated'))); }
            r.matched.forEach((t) => tags.appendChild(el('span', 'rm-tag', t)));
            item.appendChild(tags);

            r.works.forEach((w) => item.appendChild(el('div', 'rm-work', w.title + ' (' + w.year + ')')));

            item.appendChild(el('div', 'rm-stats',
                [t('matchedWorks', r.work_count, r.matched_works), 'H-Index ' + r.h_index, t('scopusDocs', r.scopus_docs), t('citations', r.citations)].join(' · ')));

            list.appendChild(item);
        });

        const more = $('rm-more');
        more.hidden = data.results.length <= 4;
        more.textContent = state.all ? t('showLess') : t('showTop', data.results.length);
        render.last = data;
    }

    root.addEventListener('click', (e) => {
        const suggestion = e.target.closest('.rm-suggest');
        if (suggestion) {
            const q = $('rm-q'), current = q.value.trim().replace(/[,;\s]+$/, '');
            q.value = current ? current + ', ' + suggestion.dataset.k : suggestion.dataset.k;
            state.all = false; load();
            return;
        }
        const chip = e.target.closest('.rm-chip');
        if (chip && !chip.disabled) {
            const t = Number(chip.dataset.t), i = state.topics.indexOf(t);
            if (i > -1) { state.topics.splice(i, 1); } else { state.topics.push(t); }
            state.all = false; syncChips(); load();
        }
    });
    $('rm-more').addEventListener('click', () => { state.all = !state.all; if (render.last) { render(render.last); } });
    $('rm-q').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => { state.all = false; load(); }, 300); });
    ['rm-kind', 'rm-prodi'].forEach((id) => $(id).addEventListener('change', () => { state.all = false; load(); }));
    $('rm-reset').addEventListener('click', () => {
        state.topics = []; state.all = false;
        $('rm-q').value = ''; $('rm-kind').value = ''; $('rm-prodi').value = '';
        syncChips(); load();
    });

    load();
})();
