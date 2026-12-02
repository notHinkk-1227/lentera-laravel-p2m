@props(['items'])

@php
    $badges = ['ok' => ['text-bg-success', 'Siap'], 'duplicate' => ['text-bg-secondary', 'Duplikat'], 'error' => ['text-bg-danger', 'Bermasalah']];
@endphp

<div class="table-responsive">
    <table class="table table-sm align-middle">
        <thead><tr><th style="width: 5rem;">Baris</th><th>Judul</th><th style="width: 7rem;">Status</th><th>Keterangan</th></tr></thead>
        <tbody>
        @foreach ($items as $item)
            <tr>
                <td>{{ $item['row'] }}</td>
                <td>{{ \Illuminate\Support\Str::limit($item['title'], 90) }}</td>
                <td><span class="badge {{ $badges[$item['status']][0] }}">{{ $badges[$item['status']][1] }}</span></td>
                <td class="small">
                    @foreach ($item['messages'] as $message)<div>{{ $message }}</div>@endforeach
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
