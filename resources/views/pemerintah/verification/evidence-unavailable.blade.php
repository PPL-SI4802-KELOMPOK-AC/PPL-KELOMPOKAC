@extends('layouts.app')
@section('title', 'Foto Bukti Belum Tersedia | TerangDesa')
@section('body-class', 'admin-page')
@section('breadcrumb', 'Bukti pendukung')

@section('content')
<div class="inspection-page">
    <section class="inspection-card inspection-empty" aria-labelledby="verification-evidence-title">
        <h1 id="verification-evidence-title">Foto bukti belum bisa dibuka</h1>
        <p>{{ $message }}</p>
        <a class="button inspection-primary" href="{{ route('pemerintah.verifikasi.show', $pengajuan) }}">Kembali ke verifikasi</a>
        @if($configured)
            <a class="button" href="{{ route('pemerintah.verifikasi.evidence', [$pengajuan, $bukti]) }}">Coba lagi</a>
        @endif
    </section>
</div>
@endsection
