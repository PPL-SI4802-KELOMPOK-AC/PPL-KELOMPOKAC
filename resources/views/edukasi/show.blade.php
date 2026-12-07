@extends('layouts.app')
@section('title', $artikel->judul.' | Edukasi PLTS | TerangDesa')
@section('breadcrumb', 'Edukasi PLTS')

@section('content')
    <article aria-labelledby="artikel-title">
        <header class="page-intro">
            <h1 id="artikel-title" style="overflow-wrap: anywhere;">{{ $artikel->judul }}</h1>
            <p>Penulis {{ $artikel->penulis?->name ?? 'tidak tersedia' }}</p>
            @if($artikel->kategori)
                <p>Kategori {{ $artikel->kategori->nama }}</p>
            @endif
            @if($artikel->waktu_terbit)
                <p>Diterbitkan <time datetime="{{ $artikel->waktu_terbit->toDateString() }}">{{ $artikel->waktu_terbit->locale('id')->translatedFormat('d M Y') }}</time></p>
            @endif
        </header>

        <div class="panel">
            @if(filled($artikel->ringkasan))
                <div class="panel-heading">
                    <p style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $artikel->ringkasan }}</p>
                </div>
            @endif

            <div class="panel-heading">
                <p style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $artikel->isi }}</p>
            </div>

            <footer class="panel-heading">
                <a class="button" href="{{ route('edukasi.index') }}">Kembali ke Edukasi</a>
            </footer>
        </div>
    </article>
@endsection
