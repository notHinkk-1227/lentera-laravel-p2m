@php
    $stats = $result['stats'];
    $stateLabels = [
        'new' => ['Baru', 'text-bg-success'],
        'updated' => ['Diperbarui', 'text-bg-info'],
        'unchanged' => ['Tanpa perubahan', 'text-bg-secondary'],
        'skipped' => ['Dilewati', 'text-bg-warning'],
    ];
    $kindLabels = ['BUKU' => 'Buku', 'HKI' => 'HKI'];
@endphp

<div class="row row-cols-2 row-cols-md-5 g-3 mb-4">
    <div class="col"><div class="card h-100"><div class="card-body"><p class="small text-body-secondary mb-1">Baris dibaca</p><p class="h2 mb-0">{{ $stats['read'] }}</p></div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body"><p class="small text-body-secondary mb-1">Karya baru</p><p class="h2 mb-0 text-success">{{ $stats['new'] }}</p></div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body"><p class="small text-body-secondary mb-1">Diperbarui</p><p class="h2 mb-0">{{ $stats['updated'] }}</p></div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body"><p class="small text-body-secondary mb-1">Tanpa perubahan</p><p class="h2 mb-0">{{ $stats['unchanged'] }}</p></div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body"><p class="small text-body-secondary mb-1">Dilewati</p><p class="h2 mb-0 text-warning">{{ $stats['skipped'] }}</p></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header">File</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nama file</th><th>Jenis</th><th>Tahun</th><th class="text-end">Baris data</th><th class="text-end">Dilewati</th></tr></thead>
            <tbody>
                @foreach ($result['files'] as $file)
                    <tr>
                        <td>{{ $file['name'] }}</td>
                        <td>{{ $kindLabels[$file['kind']] ?? $file['kind'] }}</td>
                        <td>{{ implode(', ', $file['years']) }}</td>
                        <td class="text-end">{{ $file['rows'] }}</td>
                        <td class="text-end">{{ $file['skipped'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@if ($stats['new_links'] > 0 || $stats['without_lecturer'] > 0)
    <div class="alert alert-secondary">
        @if ($stats['new_links'] > 0)<div><strong>{{ $stats['new_links'] }}</strong> tautan dosen baru akan ditambahkan.</div>@endif
        @if ($stats['without_lecturer'] > 0)<div><strong>{{ $stats['without_lecturer'] }}</strong> karya belum punya dosen yang dikenal. Karya tetap masuk dan teks penulis aslinya disimpan.</div>@endif
    </div>
@endif

@if ($result['unknown_status'] > 0)
    <div class="alert alert-warning">
        <strong>{{ $result['unknown_status'] }} baris HKI</strong> punya status yang tidak dikenali (mis. "buku" atau "penulis"; salah isi dari SINTA). Statusnya dikosongkan di rincian karya, bagian lainnya tetap diimpor.
    </div>
@endif

@if ($result['duplicate_names'] !== [])
    <div class="alert alert-warning">
        <strong>Nama kembar tidak dipakai untuk menautkan dosen</strong> (dimiliki lebih dari satu orang di data dosen):
        <ul class="mb-0">@foreach ($result['duplicate_names'] as $name)<li>{{ $name }}</li>@endforeach</ul>
    </div>
@endif

@if ($result['missing']['count'] > 0)
    <div class="alert alert-info">
        <strong>{{ $result['missing']['count'] }} karya</strong> dengan jenis dan tahun yang sama sudah ada di MAESTRO tetapi tidak ada di file ini. Karya itu tidak dihapus.
        <ul class="mb-0 mt-2 small">
            @foreach ($result['missing']['samples'] as $sample)
                <li>{{ $sample['key'] }} ({{ $sample['year'] }}): {{ $sample['title'] }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if ($result['skipped_rows'] !== [])
    <div class="card mb-4">
        <div class="card-header">Baris yang tidak bisa dibaca</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>File</th><th>Baris</th><th>Alasan</th></tr></thead>
                <tbody>
                    @foreach ($result['skipped_rows'] as $skipped)
                        <tr><td>{{ $skipped['file'] }}</td><td>{{ $skipped['row'] }}</td><td>{{ $skipped['message'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<div class="card">
    <div class="card-header">
        Rincian karya
        <span class="text-body-secondary small ms-2">menampilkan {{ count($result['rows']) }} dari {{ $result['rows_total'] }}; yang dilewati, baru, dan diperbarui didahulukan</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr><th>Jenis</th><th>ISBN / Nomor</th><th>Tahun</th><th>Judul</th><th>Dosen terdeteksi</th><th>Tindakan</th></tr>
            </thead>
            <tbody>
                @foreach ($result['rows'] as $row)
                    @php [$label, $badge] = $stateLabels[$row['state']]; @endphp
                    <tr>
                        <td>{{ $kindLabels[$row['kind']] ?? $row['kind'] }}</td>
                        <td class="text-nowrap">{{ $row['key'] }}</td>
                        <td>{{ $row['year'] }}</td>
                        <td>{{ $row['title'] }}</td>
                        <td class="text-body-secondary">{{ $row['lecturers'] === [] ? '-' : implode('; ', $row['lecturers']) }}</td>
                        <td>
                            <span class="badge {{ $badge }}">{{ $label }}</span>
                            @if ($row['message'])<div class="small text-body-secondary">{{ $row['message'] }}</div>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
