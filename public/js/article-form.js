/* Form tambah/ubah karya LENTERA (admin). Tanpa dependensi. Semua teks dari pengguna dipasang lewat
   textContent / value (bukan innerHTML) agar aman dari XSS. */
(function () {
    'use strict';

    var form = document.getElementById('article-form');
    if (!form) { return; }
    var data = JSON.parse(document.getElementById('form-data').textContent);

    // ---- 1. Bagian yang berubah menurut tipe karya --------------------------------
    var sections = form.querySelectorAll('[data-type-section]');
    function currentType() {
        var checked = form.querySelector('input[name="type"]:checked');
        return checked ? checked.value : 'RESEARCH';
    }
    function applyType() {
        var type = currentType();
        sections.forEach(function (section) {
            var show = section.getAttribute('data-type-section') === type;
            section.hidden = !show;
            // Kolom pada bagian tersembunyi dinonaktifkan agar tidak ikut terkirim.
            section.querySelectorAll('input, select, textarea').forEach(function (el) { el.disabled = !show; });
        });
        if (type === 'RESEARCH') { applyThemes(); }
    }
    form.querySelectorAll('input[name="type"]').forEach(function (r) { r.addEventListener('change', applyType); });

    // ---- 2. Tema penelitian mengikuti spesialisasi topik --------------------------
    var topicSelect = document.getElementById('topic-research');
    var themeHint = document.getElementById('themes-hint');
    function applyThemes() {
        var option = topicSelect.options[topicSelect.selectedIndex];
        var stream = option ? option.getAttribute('data-stream') : null;
        themeHint.hidden = !!stream;
        form.querySelectorAll('[data-theme-streams]').forEach(function (cell) {
            var allowed = (cell.getAttribute('data-theme-streams') || '').split(',').filter(Boolean);
            var show = !!stream && allowed.indexOf(stream) !== -1;
            cell.hidden = !show;
            var box = cell.querySelector('input');
            if (!show) { box.checked = false; }
            box.disabled = !show;
        });
    }
    topicSelect.addEventListener('change', applyThemes);

    // ---- 2b. Prodi mengikuti fakultas ----------------------------------------------
    var facultySelect = document.getElementById('faculty_id');
    var programSelect = document.getElementById('study_program_id');
    function applyPrograms() {
        var facultyId = facultySelect.value;
        Array.prototype.forEach.call(programSelect.options, function (opt) {
            if (!opt.value) { return; }
            var show = !!facultyId && opt.getAttribute('data-faculty') === facultyId;
            opt.hidden = !show; opt.disabled = !show;
        });
        var current = programSelect.options[programSelect.selectedIndex];
        if (current && current.value && current.disabled) { programSelect.value = ''; }
    }
    facultySelect.addEventListener('change', applyPrograms);
    applyPrograms();

    // ---- 3. Kata kunci ------------------------------------------------------------
    var kwInput = document.getElementById('kw-input');
    var kwChips = document.getElementById('kw-chips');
    var keywords = [];
    function renderKeywords() {
        kwChips.textContent = '';
        keywords.forEach(function (word, index) {
            var chip = document.createElement('span');
            chip.className = 'badge text-bg-secondary d-inline-flex align-items-center gap-1 fs-6 fw-normal';
            chip.appendChild(document.createTextNode(word));
            var hidden = document.createElement('input');
            hidden.type = 'hidden'; hidden.name = 'keywords[]'; hidden.value = word;
            var remove = document.createElement('button');
            remove.type = 'button'; remove.className = 'btn-close btn-close-white ms-1';
            remove.style.fontSize = '.6rem'; remove.setAttribute('aria-label', 'Hapus ' + word);
            remove.addEventListener('click', function () { keywords.splice(index, 1); renderKeywords(); });
            chip.appendChild(hidden); chip.appendChild(remove);
            kwChips.appendChild(chip);
        });
    }
    function addKeyword(raw) {
        var word = raw.trim();
        if (!word || keywords.length >= 15) { return; }
        var exists = keywords.some(function (k) { return k.toLowerCase() === word.toLowerCase(); });
        if (!exists) { keywords.push(word); renderKeywords(); }
    }
    kwInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); addKeyword(kwInput.value); kwInput.value = ''; }
    });
    kwInput.addEventListener('blur', function () { addKeyword(kwInput.value); kwInput.value = ''; });
    (data.keywords || []).forEach(function (k) { addKeyword(String(k)); });

    // ---- 4. Penulis ---------------------------------------------------------------
    var list = document.getElementById('authors-list');
    var nextIndex = 0;
    var correspondingIndex = null;

    function field(name, value) {
        var input = document.createElement('input');
        input.type = 'hidden'; input.name = name; input.value = value;
        return input;
    }
    function iconButton(icon, label, onClick) {
        var btn = document.createElement('button');
        btn.type = 'button'; btn.className = 'btn btn-sm btn-outline-secondary';
        btn.setAttribute('aria-label', label); btn.title = label;
        var i = document.createElement('i'); i.className = 'bi bi-' + icon; btn.appendChild(i);
        btn.addEventListener('click', onClick);
        return btn;
    }
    function hasAuthorId(id) { return !!list.querySelector('[data-author-id="' + id + '"]'); }

    function addRow(a) {
        var index = nextIndex++;
        var row = document.createElement('div');
        row.className = 'list-group-item d-flex flex-wrap align-items-center gap-2';
        if (a.author_id) { row.setAttribute('data-author-id', a.author_id); }

        var radio = document.createElement('input');
        radio.type = 'radio'; radio.name = 'corresponding'; radio.value = index;
        radio.className = 'form-check-input mt-0'; radio.title = 'Penulis korespondensi';
        radio.setAttribute('aria-label', 'Jadikan penulis korespondensi');
        radio.addEventListener('change', function () { correspondingIndex = index; });
        if (correspondingIndex === index) { radio.checked = true; }

        var label = document.createElement('div');
        label.className = 'flex-grow-1';
        var strong = document.createElement('strong');
        strong.textContent = a.name;
        var meta = document.createElement('div');
        meta.className = 'small text-body-secondary';
        meta.textContent = [a.type_label || a.type, a.affiliation].filter(Boolean).join(' · ');
        label.appendChild(strong); label.appendChild(meta);

        row.appendChild(radio); row.appendChild(label);
        // Semua kolom ikut terkirim supaya isian bisa dipulihkan bila validasi gagal; bila author_id
        // ada, server memakai penulis terdaftar dan mengabaikan kolom lain.
        if (a.author_id) { row.appendChild(field('authors[' + index + '][author_id]', a.author_id)); }
        row.appendChild(field('authors[' + index + '][name]', a.name));
        row.appendChild(field('authors[' + index + '][type]', a.type));
        row.appendChild(field('authors[' + index + '][affiliation]', a.affiliation || ''));

        row.appendChild(iconButton('arrow-up', 'Naikkan', function () { if (row.previousElementSibling) { list.insertBefore(row, row.previousElementSibling); } }));
        row.appendChild(iconButton('arrow-down', 'Turunkan', function () { if (row.nextElementSibling) { list.insertBefore(row.nextElementSibling, row); } }));
        row.appendChild(iconButton('x-lg', 'Hapus penulis', function () { row.remove(); ensureCorresponding(); }));
        list.appendChild(row);
        return row;
    }
    function ensureCorresponding() {
        if (!list.querySelector('input[name="corresponding"]:checked')) {
            var first = list.querySelector('input[name="corresponding"]');
            if (first) { first.checked = true; correspondingIndex = parseInt(first.value, 10); }
        }
    }

    correspondingIndex = typeof data.corresponding === 'number' ? data.corresponding : 0;
    (data.authors || []).forEach(function (a) { addRow(a); });
    ensureCorresponding();

    // Cari penulis terdaftar
    var searchInput = document.getElementById('author-search');
    var results = document.getElementById('author-results');
    var timer = null;
    searchInput.addEventListener('input', function () {
        clearTimeout(timer);
        var q = searchInput.value.trim();
        results.textContent = '';
        if (q.length < 2) { return; }
        timer = setTimeout(function () {
            fetch(data.searchUrl + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : []; })
                .then(function (items) {
                    results.textContent = '';
                    if (!items.length) {
                        var none = document.createElement('div');
                        none.className = 'list-group-item small text-body-secondary';
                        none.textContent = 'Tidak ada penulis cocok. Tambahkan sebagai penulis baru.';
                        results.appendChild(none);
                        return;
                    }
                    items.forEach(function (item) {
                        var btn = document.createElement('button');
                        btn.type = 'button'; btn.className = 'list-group-item list-group-item-action small';
                        btn.textContent = item.name + ' — ' + item.type_label + (item.affiliation ? ' · ' + item.affiliation : '');
                        btn.addEventListener('click', function () {
                            if (!hasAuthorId(item.id)) { addRow({ author_id: item.id, name: item.name, type: item.type, type_label: item.type_label, affiliation: item.affiliation }); }
                            ensureCorresponding(); results.textContent = ''; searchInput.value = '';
                        });
                        results.appendChild(btn);
                    });
                })
                .catch(function () { results.textContent = ''; });
        }, 250);
    });

    // Tambah penulis baru
    var extName = document.getElementById('ext-name');
    document.getElementById('ext-add').addEventListener('click', function () {
        var name = extName.value.trim();
        if (!name) { extName.focus(); return; }
        var type = document.getElementById('ext-type').value;
        var labels = { DOSEN: 'Dosen', MAHASISWA: 'Mahasiswa', EKSTERNAL: 'Eksternal' };
        addRow({ name: name, type: type, type_label: labels[type] || type, affiliation: document.getElementById('ext-aff').value.trim() });
        ensureCorresponding();
        extName.value = ''; document.getElementById('ext-aff').value = '';
    });
    extName.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); document.getElementById('ext-add').click(); } });

    // Enter di kolom teks lain tidak boleh mengirim form secara tidak sengaja
    form.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'submit') { e.preventDefault(); }
    });

    applyType();
})();
