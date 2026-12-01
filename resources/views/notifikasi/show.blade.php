@extends('layouts.app')

@section('title', 'Detail Notifikasi | TerangDesa')
@section('content')
    <p><a href="{{ route('notifikasi.index') }}">Kembali ke Kotak Masuk</a></p>
    <header class="page-heading">
        <h1>Detail Notifikasi</h1>
        <p dusk="jumlah-belum-dibaca">{{ $unread }} belum dibaca</p>
    </header>
    <section class="panel" style="padding: 1.5rem">
        <dl>
            <dt>Nomor pengajuan</dt><dd>{{ $notification->nomor_tiket }}</dd>
            @if ($notification->riwayat_status_id === null)
                <dt>Pesan</dt><dd>{{ $notification->pesan }}</dd>
            @else
                <dt>Status baru</dt><dd>{{ ucfirst($notification->status_baru) }}</dd>
                <dt>Waktu perubahan</dt><dd>{{ \Illuminate\Support\Carbon::parse($notification->waktu_perubahan)->format('d/m/Y H:i') }}</dd>
            @endif
            <dt>Status baca</dt><dd dusk="status-baca">{{ $notification->dibaca_pada ? 'Sudah dibaca' : 'Belum dibaca' }}</dd>
        </dl>
        <p><a class="button" href="{{ route('pengajuan.riwayat.show', $notification->pengajuan_id) }}">Lihat Pengajuan</a></p>
        @if (! $notification->dibaca_pada)
            <form method="POST" action="{{ route('notifikasi.read', $notification) }}">
                @csrf
                @method('PATCH')
                <button class="button button--primary" type="submit">Tandai Dibaca</button>
            </form>
        @endif
        <form method="POST" action="{{ route('notifikasi.destroy', $notification) }}"
            onsubmit="return confirm('Hapus notifikasi ini?')">
            @csrf
            @method('DELETE')
            <button class="button" type="submit">Hapus</button>
        </form>
    </section>
@endsection
