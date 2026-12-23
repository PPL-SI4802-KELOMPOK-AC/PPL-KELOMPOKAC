@extends('layouts.app')

@section('title', 'Detail Notifikasi | TerangDesa')
@section('content')
    @include('notifikasi.styles')
    <div class="notification-page">
        <a class="notification-back" href="{{ route('notifikasi.index') }}">Kembali ke Kotak Masuk</a>
        <header class="notification-heading">
            <h1>Detail Notifikasi</h1>
            <p class="notification-count" dusk="jumlah-belum-dibaca">{{ $unread }} belum dibaca</p>
        </header>
        <section class="panel notification-panel">
            <dl class="notification-detail">
                <div class="notification-field">
                    <dt>Nomor pengajuan</dt>
                    <dd>{{ $notification->nomor_tiket }}</dd>
                </div>
                @if ($notification->riwayat_status_id === null)
                    <div class="notification-field">
                        <dt>Pesan</dt><dd>{{ $notification->pesan }}</dd>
                    </div>
                @else
                    <div class="notification-field">
                        <dt>Status baru</dt><dd><span class="notification-pill notification-pill--status {{ match ($notification->status_baru) { 'ditolak' => 'notification-pill--rejected', 'diproses' => 'notification-pill--processing', default => '' } }}">{{ ucfirst($notification->status_baru) }}</span></dd>
                    </div>
                    <div class="notification-field">
                        <dt>Waktu perubahan</dt><dd>@include('partials.wib-time', ['timestamp' => $notification->waktu_perubahan, 'seconds' => false])</dd>
                    </div>
                @endif
                <div class="notification-field">
                    <dt>Status baca</dt><dd dusk="status-baca"><span class="notification-pill{{ $notification->dibaca_pada ? '' : ' notification-pill--unread' }}">{{ $notification->dibaca_pada ? 'Sudah dibaca' : 'Belum dibaca' }}</span></dd>
                </div>
            </dl>
            <div class="notification-actions">
                <a class="notification-action" href="{{ route('pengajuan.riwayat.show', $notification->pengajuan_id) }}">Lihat Pengajuan</a>
                @if (! $notification->dibaca_pada)
                    <form method="POST" action="{{ route('notifikasi.read', $notification) }}">
                        @csrf
                        @method('PATCH')
                        <button class="notification-action notification-action--primary" type="submit">Tandai Dibaca</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('notifikasi.destroy', $notification) }}" onsubmit="return confirm('Hapus notifikasi ini?')">
                    @csrf
                    @method('DELETE')
                    <button class="notification-action notification-action--danger" type="submit">Hapus</button>
                </form>
            </div>
        </section>
    </div>
@endsection
