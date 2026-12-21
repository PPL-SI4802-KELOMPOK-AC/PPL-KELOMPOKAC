@extends('layouts.app')

@section('title', 'Draf laporan | TerangDesa')
@section('breadcrumb', 'Laporan')

@section('content')
@php
    $access = app(\App\Services\StaffAccess::class);
    $canEdit = $access->allows(auth()->user(), 'laporan.update');
    $canDelete = $access->allows(auth()->user(), 'laporan.delete');
    $canCreate = $access->allows(auth()->user(), 'laporan.create');
@endphp
<div class="report-page">
    <header class="report-heading"><div><p class="eyebrow">RUANG PEMERINTAH</p><h1>Draf laporan elektrifikasi</h1><p>Lihat dan kelola laporan yang sudah disimpan.</p></div>
        @if($canCreate)
            <a class="button button--primary" href="{{ route('pemerintah.laporan.create') }}">Buat laporan</a>
        @endif
    </header>
    @if(session('notice'))<div class="report-notice" role="status">{{ session('notice') }}</div>@endif
    <section class="report-panel" aria-labelledby="report-drafts-title">
        <div class="report-section-heading"><div><h2 id="report-drafts-title">Draf laporan saya</h2><p>Setiap draf hanya dapat dibuka dan dikelola oleh pembuatnya.</p></div><span class="report-count">{{ $drafts->count() }} draf</span></div>
        @forelse($drafts as $draft)
            <article class="report-draft-row">
                <div>
                    <a href="{{ route('pemerintah.laporan.show', $draft) }}"><strong>{{ $draft->judul }}</strong></a>
                    <small>{{ $draft->periode_awal->locale('id')->translatedFormat('d M Y') }}
                        – {{ $draft->periode_akhir->locale('id')->translatedFormat('d M Y') }}
                        · Diperbarui {{ $draft->updated_at->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }} WIB</small>
                </div>
                <div class="report-draft-actions"><a class="button" href="{{ route('pemerintah.laporan.show', $draft) }}">Lihat</a>
                    @if($canEdit)
                        <a class="button" href="{{ route('pemerintah.laporan.edit', $draft) }}">Edit</a>
                    @endif
                    @if($canDelete)
                        <form method="POST" action="{{ route('pemerintah.laporan.destroy', $draft) }}" onsubmit="return confirm('Hapus draf laporan ini? Data sumber tidak akan berubah.');">@csrf @method('DELETE')<button class="report-delete" type="submit">Hapus</button></form>
                    @endif
                </div>
            </article>
        @empty
            <p class="report-empty">Belum ada draf laporan.@if($canCreate) Pilih <strong>Buat laporan</strong> untuk memulai.@endif</p>
        @endforelse
    </section>
</div>
@endsection
