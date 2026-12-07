@extends('layouts.dashboard')

@section('title', 'Ubah fakultas')

@section('content')
<x-admin.page-header title="Ubah fakultas" icon="building" />

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ route('admin.faculties.update', $faculty->id) }}" class="card card-body vstack gap-3" style="max-width: 640px;">
    @csrf
    @method('PUT')
    <div>
        <label for="name" class="form-label">Nama fakultas</label>
        <input type="text" id="name" name="name" value="{{ old('name', $faculty->name) }}" maxlength="150" class="form-control" required>
    </div>
    <div>
        <label for="code" class="form-label">Singkatan <span class="text-body-secondary small">(opsional)</span></label>
        <input type="text" id="code" name="code" value="{{ old('code', $faculty->code) }}" maxlength="30" class="form-control">
    </div>
    <div class="form-actions">
        <button type="submit" class="btn btn-lentera">Simpan</button>
        <a href="{{ route('admin.faculties.index') }}" class="btn btn-outline-secondary">Batal</a>
    </div>
</form>
@endsection
