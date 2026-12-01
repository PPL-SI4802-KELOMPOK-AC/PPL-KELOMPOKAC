@extends('layouts.app')
@section('title', 'Tindak lanjut pengajuan | TerangDesa')
@section('body-class', 'admin-page')
@section('breadcrumb', 'Tindak lanjut')
@section('content')
    <p><a href="{{ route('pemerintah.tindak-lanjut.index') }}">Kembali ke daftar tindak lanjut</a></p>
    <header class="page-heading">
        <h1>Tindak lanjut pengajuan</h1>
        <p>{{ $pengajuan->nomor_tiket }}</p>
        <p dusk="status-pengajuan">{{ ucfirst($pengajuan->status_terkini) }}</p>
    </header>
    @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
    @if ($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif

    <section class="panel" style="padding:1.5rem">
        <h2>Tindakan petugas</h2>
        @if ($terminal)
            <p>Alur tindak lanjut pengajuan ini sudah berakhir.</p>
        @elseif ($outcome === null)
            <p>Hasil verifikasi final belum tersedia untuk pengajuan ini.</p>
        @elseif ($actions === [])
            <p>Tidak ada tindakan untuk status dan hasil verifikasi ini.</p>
        @else
            @foreach ($actions as $status => $label)
                <form method="POST" action="{{ route('pemerintah.tindak-lanjut.store', $pengajuan) }}" dusk="form-tindak-lanjut">
                    @csrf
                    <input type="hidden" name="status_awal" value="{{ $pengajuan->status_terkini }}">
                    @if ($status === 'ditolak')
                        <label for="alasan">Alasan penolakan (dapat dilihat pengusul)</label>
                        <textarea name="alasan" id="alasan" rows="3" maxlength="2000">{{ old('alasan') }}</textarea>
                    @endif
                    <button type="submit" class="button button--primary" name="tindakan" value="{{ $status }}">{{ $label }}</button>
                </form>
            @endforeach
        @endif
    </section>
    <section class="panel" style="padding:1.5rem">
        <h2>Riwayat tindak lanjut</h2>
        <ul dusk="riwayat-tindak-lanjut">
            @forelse ($history as $entry)
                <li dusk="entri-tindak-lanjut">
                    {{ ucfirst($entry->status_sebelumnya) }} → {{ ucfirst($entry->status_baru) }} · {{ $entry->created_at }}
                    @if ($entry->catatan) <p>{{ $entry->catatan }}</p> @endif
                </li>
            @empty
                <li>Belum ada perubahan status dari tindak lanjut.</li>
            @endforelse
        </ul>
    </section>
@endsection
