{{-- Pemilih warna sementara untuk membandingkan palet; hapus setelah satu palet dipilih. --}}
<div class="dropdown">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('Pilih versi warna') }}" title="{{ __('Pilih versi warna') }}">
        <i class="bi bi-palette"></i>
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        @foreach ([
            'biru' => ['Biru Logo', '#383b86', '#ea8a1c'],
            'oranye' => ['Oranye Hangat', '#b05800', '#383b86'],
            'duo' => ['Biru & Oranye', '#ea8a1c', '#383b86'],
            'lembut' => ['Indigo Lembut', '#4f53b0', '#eeeef9'],
        ] as $palette => [$label, $first, $second])
            <li>
                <button type="button" class="dropdown-item d-flex align-items-center gap-2" data-palette-option="{{ $palette }}">
                    <span class="palette-swatch" style="background: {{ $first }};"></span><span class="palette-swatch" style="background: {{ $second }};"></span>{{ __($label) }}
                </button>
            </li>
        @endforeach
    </ul>
</div>
<script src="{{ asset('js/palette-picker.js') }}" defer></script>
