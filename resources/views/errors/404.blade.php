@extends('layouts.public')

@section('title', 'Halaman tidak ditemukan')

@section('content')
<div class="container-fluid px-lg-5 py-5 text-center">
    <i class="bi bi-compass fs-1 text-body-secondary"></i>
    <h1 class="h3 mt-3">Halaman tidak ditemukan</h1>
    <p class="text-body-secondary">Karya atau halaman yang Anda cari tidak ada, atau belum diterbitkan.</p>
    <a href="{{ route('home') }}" class="btn btn-lentera">Kembali ke beranda</a>
</div>
@endsection
