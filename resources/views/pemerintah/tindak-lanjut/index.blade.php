@extends('layouts.app')
@section('title', 'Daftar tindak lanjut | TerangDesa')
@section('body-class', 'admin-page')
@section('breadcrumb', 'Tindak lanjut')
@section('content')
    <header class="page-heading"><h1>Daftar tindak lanjut</h1></header>
    <section class="panel" style="padding:1.5rem">
        @forelse ($pengajuans as $pengajuan)
            <p>
                <a href="{{ route('pemerintah.tindak-lanjut.show', $pengajuan) }}">{{ $pengajuan->nomor_tiket }}</a>
                <span>{{ ucfirst($pengajuan->status_terkini) }}</span>
            </p>
        @empty
            <p>Belum ada pengajuan yang ditugaskan kepada Anda.</p>
        @endforelse
        {{ $pengajuans->links() }}
    </section>
@endsection
