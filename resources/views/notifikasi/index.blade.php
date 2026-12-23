@extends('layouts.app')

@section('title', 'Kotak Masuk | TerangDesa')
@section('content')
    @include('notifikasi.styles')
    <div class="notification-page">
        <header class="notification-heading">
            <h1>Kotak Masuk</h1>
            <p class="notification-count" dusk="jumlah-belum-dibaca">{{ $unread }} belum dibaca</p>
        </header>
        @if (session('status'))
            <p class="notification-feedback" role="status">{{ session('status') }}</p>
        @endif
        <section class="panel notification-panel" aria-label="Daftar notifikasi">
            @if ($notifications->isEmpty())
                <p class="notification-empty">Kotak masuk kosong.</p>
            @else
                <ul class="notification-list" dusk="daftar-notifikasi">
                    @foreach ($notifications as $item)
                        <li class="notification-item{{ $item->dibaca_pada ? '' : ' notification-item--unread' }}" dusk="entri-notifikasi">
                            <span class="notification-icon" aria-hidden="true">✉</span>
                            <div>
                                <a href="{{ route('notifikasi.show', $item) }}">{{ $item->nomor_tiket }} · {{ $item->status_baru ? ucfirst($item->status_baru) : 'Pemberitahuan' }}</a>
                                @if ($item->waktu_perubahan)
                                    @include('partials.wib-time', ['timestamp' => $item->waktu_perubahan, 'seconds' => false])
                                @endif
                            </div>
                            <span class="notification-pill{{ $item->dibaca_pada ? '' : ' notification-pill--unread' }}">{{ $item->dibaca_pada ? 'Sudah dibaca' : 'Belum dibaca' }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="notification-pagination">{{ $notifications->links() }}</div>
            @endif
        </section>
    </div>
@endsection
