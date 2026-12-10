@extends('layouts.admin')
@section('title', 'Pratinjau Artikel | Admin TerangDesa')
@section('breadcrumb', 'Pratinjau Artikel')

@section('content')
<section class="admin-intro">
    <div><h1>Pratinjau Artikel</h1></div>
    <div class="admin-intro-actions">
        <a class="button" href="{{ route('admin.artikel.index') }}">Kembali ke Daftar</a>
        <a class="button" href="{{ route('admin.artikel.edit', ['artikel' => $artikel->id]) }}">Kembali ke Editor</a>
    </div>
</section>

<article class="panel admin-form-panel" aria-labelledby="artikel-preview-title">
    <header class="admin-section-title">
        <h2 id="artikel-preview-title" style="overflow-wrap: anywhere; display: block;">{{ $artikel->judul }}</h2>
        <p>
            <span @class(['admin-access', 'is-inactive' => $artikel->status !== 'terbit'])>
                <span aria-hidden="true"></span>
                {{ match ($artikel->status) {
                    'draft' => 'Draf',
                    'terbit' => 'Terbit',
                    default => $artikel->status,
                } }}
            </span>
        </p>
        <p>Penulis {{ $artikel->penulis?->name ?? 'tidak tersedia' }}</p>
        <p>Kategori {{ $artikel->kategori?->nama ?? 'Tanpa kategori' }}</p>
    </header>

    @if(filled($artikel->ringkasan))
        <h3>Ringkasan</h3>
        <p style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $artikel->ringkasan }}</p>
    @endif

    <h3>Isi Artikel</h3>
    <p style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $artikel->isi }}</p>
</article>
@endsection
