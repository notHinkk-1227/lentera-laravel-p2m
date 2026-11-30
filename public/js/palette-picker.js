// Pemilih warna sementara: menyimpan palet di browser pengunjung ini saja.
(function () {
    var root = document.documentElement;

    function markActive() {
        document.querySelectorAll('[data-palette-option]').forEach(function (option) {
            option.classList.toggle('active', option.dataset.paletteOption === root.getAttribute('data-palette'));
        });
    }

    document.querySelectorAll('[data-palette-option]').forEach(function (option) {
        option.addEventListener('click', function () {
            root.setAttribute('data-palette', option.dataset.paletteOption);
            try { localStorage.setItem('lentera-palette', option.dataset.paletteOption); } catch (e) {}
            markActive();
        });
    });

    markActive();
})();
