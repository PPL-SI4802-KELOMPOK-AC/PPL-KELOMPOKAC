@extends('layouts.app')

@section('title', 'Kotak Masuk | TerangDesa')
@section('content')
    <header class="page-heading">
        <h1>Kotak Masuk</h1>
        <p dusk="jumlah-belum-dibaca">{{ $unread }} belum dibaca</p>
    </header>
    @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
    <section class="panel" style="padding: 1.5rem">
        @if ($notifications->isEmpty())
            <p>Kotak masuk kosong.</p>
        @else
            <ul dusk="daftar-notifikasi">
                @foreach ($notifications as $item)
                    <li dusk="entri-notifikasi">
                        <a href="{{ route('notifikasi.show', $item) }}">{{ $item->nomor_tiket }} · {{ $item->status_baru ? ucfirst($item->status_baru) : 'Pemberitahuan' }}</a>
                        <span>{{ $item->dibaca_pada ? 'Sudah dibaca' : 'Belum dibaca' }}</span>
                        @if ($item->waktu_perubahan)
                            <time datetime="{{ \Illuminate\Support\Carbon::parse($item->waktu_perubahan)->toAtomString() }}">
                                {{ \Illuminate\Support\Carbon::parse($item->waktu_perubahan)->format('d/m/Y H:i') }}
                            </time>
                        @endif
                    </li>
                @endforeach
            </ul>
            {{ $notifications->links() }}
        @endif
    </section>
@endsection
