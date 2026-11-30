// Riset Match di profil dosen: mencari dosen yang cocok diajak berkolaborasi.
(function () {
    const root = document.getElementById('riset-match');
    if (!root) { return; }
    const endpoint = root.dataset.endpoint;
    const profileBase = root.dataset.profileBase;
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
        state.topics.forEach((t) => p.append('topics[]', t));
        if ($('rm-q').value.trim()) { p.set('q', $('rm-q').value.trim()); }
        if ($('rm-kind').value) { p.set('kind', $('rm-kind').value); }
        if ($('rm-prodi').value) { p.set('prodi', $('rm-prodi').value); }
        if ($('rm-new').checked) { p.set('new_only', '1'); }
        return p;
    }

    function syncChips() {
        root.querySelectorAll('.rm-chip').forEach((b) => b.setAttribute('aria-pressed', String(state.topics.includes(b.dataset.t))));
        $('rm-count').textContent = state.topics.length + ' dipilih';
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
            .catch((e) => { if (e.name !== 'AbortError') { showMessage('Gagal memuat rekomendasi', 'Muat ulang halaman, lalu coba lagi.'); } });
    }

    function init(data) {
        const box = $('rm-topics');
        box.textContent = '';
        data.topics.forEach((t) => {
            const b = el('button', 'rm-chip', t);
            b.type = 'button'; b.dataset.t = t; b.setAttribute('aria-pressed', 'false');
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

    function render(data) {
        const hasInput = state.topics.length || $('rm-q').value.trim();
        $('rm-title').textContent = hasInput ? data.count + ' dosen cocok' : 'Rekomendasi';
        $('rm-note').textContent = hasInput && data.count ? 'Urut kecocokan' : '';
        if (!hasInput) { return showMessage('Belum ada topik dipilih', 'Pilih topik di samping atau ketik kata kunci.'); }
        if (!data.count) { return showMessage('Belum ada yang cocok', 'Tambah topik, kurangi kata kunci, atau pilih semua program studi.'); }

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
            if (r.collab) { tags.appendChild(el('span', 'rm-tag prev', 'Pernah berkolaborasi')); }
            r.matched.forEach((t) => tags.appendChild(el('span', 'rm-tag', t)));
            item.appendChild(tags);

            r.works.forEach((w) => item.appendChild(el('div', 'rm-work', w.title + ' (' + w.year + ')')));

            item.appendChild(el('div', 'rm-stats',
                ['H-Index ' + r.h_index, r.scopus_docs + ' dokumen Scopus', r.citations + ' sitasi', r.work_count + ' karya'].join(' · ')));

            list.appendChild(item);
        });

        const more = $('rm-more');
        more.hidden = data.results.length <= 4;
        more.textContent = state.all ? 'Tampilkan lebih sedikit' : 'Lihat ' + data.results.length + ' teratas';
        render.last = data;
    }

    root.addEventListener('click', (e) => {
        const chip = e.target.closest('.rm-chip');
        if (chip) {
            const t = chip.dataset.t, i = state.topics.indexOf(t);
            if (i > -1) { state.topics.splice(i, 1); } else { state.topics.push(t); }
            state.all = false; syncChips(); load();
        }
    });
    $('rm-more').addEventListener('click', () => { state.all = !state.all; if (render.last) { render(render.last); } });
    $('rm-q').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => { state.all = false; load(); }, 300); });
    ['rm-kind', 'rm-prodi', 'rm-new'].forEach((id) => $(id).addEventListener('change', () => { state.all = false; load(); }));
    $('rm-reset').addEventListener('click', () => {
        state.topics = []; state.all = false;
        $('rm-q').value = ''; $('rm-kind').value = ''; $('rm-prodi').value = ''; $('rm-new').checked = false;
        syncChips(); load();
    });

    load();
})();
