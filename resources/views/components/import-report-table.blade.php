@props(['items', 'rowHeading' => 'Baris', 'titleHeading' => 'Judul'])

@php
    $badges = [
        'ok' => ['text-bg-success', 'Siap'],
        'duplicate' => ['text-bg-secondary', 'Duplikat'],
        'skipped' => ['text-bg-secondary', 'Dilewati'],
        'review' => ['text-bg-warning', 'Periksa'],
        'error' => ['text-bg-danger', 'Bermasalah'],
    ];
@endphp

<div class="table-responsive report-scroll">
    <table class="table table-admin table-hover align-middle">
        <thead><tr><th style="width: 5rem;">{{ $rowHeading }}</th><th>{{ $titleHeading }}</th><th style="width: 7rem;">Status</th><th>Keterangan</th></tr></thead>
        <tbody>
        @foreach ($items as $item)
            <tr>
                <td class="text-body-secondary">{{ $item['row'] }}</td>
                <td>{{ \Illuminate\Support\Str::limit($item['title'], 90) }}</td>
                <td><span class="badge {{ $badges[$item['status']][0] }}">{{ $badges[$item['status']][1] }}</span></td>
                <td class="small">
                    @foreach ($item['messages'] as $message)<div>{{ $message }}</div>@endforeach
                    @if (! empty($item['suggestion']))
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" form="commit-form" name="links[{{ $item['suggestion']['key'] }}]" value="{{ $item['suggestion']['author_id'] }}" id="link-{{ $item['suggestion']['key'] }}">
                            <label class="form-check-label" for="link-{{ $item['suggestion']['key'] }}">{{ $item['suggestion']['label'] }}</label>
                        </div>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
