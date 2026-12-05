@props(['notes'])

@php($styles = ['info' => 'alert-info', 'warning' => 'alert-warning', 'danger' => 'alert-danger'])

@foreach ($notes as $note)
    <div class="alert {{ $styles[$note['level']] ?? 'alert-info' }}" role="alert">
        <div>{{ $note['title'] }}</div>
        @if ($note['lines'] !== [])
            <ul class="mb-0 mt-1 small">
                @foreach (array_slice($note['lines'], 0, 30) as $line)<li>{{ $line }}</li>@endforeach
            </ul>
            @if (count($note['lines']) > 30)<div class="small mt-1">dan {{ count($note['lines']) - 30 }} lainnya.</div>@endif
        @endif
    </div>
@endforeach
