<script>
    // Terapkan tema dan palet tersimpan sebelum halaman digambar, supaya tidak berkedip.
    try {
        var t = localStorage.getItem('lentera-theme'); if (t) document.documentElement.setAttribute('data-bs-theme', t);
        var p = localStorage.getItem('lentera-palette'); if (p) document.documentElement.setAttribute('data-palette', p);
    } catch (e) {}
</script>
<link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
<link href="{{ asset('vendor/bootstrap-icons/font/bootstrap-icons.min.css') }}" rel="stylesheet">
<link href="{{ asset('css/palettes.css') }}" rel="stylesheet">
<link href="{{ asset('css/lentera.css') }}" rel="stylesheet">
