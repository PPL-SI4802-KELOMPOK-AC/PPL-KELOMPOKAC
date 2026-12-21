@extends('layouts.app')

@section('title', $laporan->judul.' | TerangDesa')
@section('breadcrumb', 'Detail draf laporan')

@section('content')
@php
    $access = app(\App\Services\StaffAccess::class);
    $canEdit = $access->allows(auth()->user(), 'laporan.update');
    $canDelete = $access->allows(auth()->user(), 'laporan.delete');
@endphp
<div class="report-page">
    <header class="report-heading"><div><p class="eyebrow">RUANG PEMERINTAH</p><h1>{{ $laporan->judul }}</h1><p>Draf tersimpan · Diperbarui {{ $laporan->updated_at->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }} WIB</p></div><div class="report-heading-actions"><a class="button" href="{{ route('pemerintah.laporan.index') }}">Daftar draf</a>
        @if($canEdit)
            <a class="button button--primary" href="{{ route('pemerintah.laporan.edit', $laporan) }}">Edit draf</a>
        @endif
    </div></header>
    @if(session('notice'))<div class="report-notice" role="status">{{ session('notice') }}</div>@endif
    @include('pemerintah.laporan._preview-data')
    <section class="report-panel report-detail-actions"><p>Draf ini disimpan oleh {{ $laporan->user->name }}. Menghapus draf tidak mengubah data wilayah, pengajuan, atau progres sumber.</p>
        @if($canDelete)
            <form method="POST" action="{{ route('pemerintah.laporan.destroy', $laporan) }}" onsubmit="return confirm('Hapus draf laporan ini? Data sumber tidak akan berubah.');">@csrf @method('DELETE')<button class="report-delete" type="submit">Hapus draf</button></form>
        @endif
    </section>
</div>
@endsection
