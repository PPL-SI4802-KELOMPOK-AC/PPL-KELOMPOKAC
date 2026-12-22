@extends('layouts.app')
@section('title', 'Daftar tindak lanjut | TerangDesa')
@section('body-class', 'admin-page follow-up-page')
@section('breadcrumb', 'Tindak lanjut')

@section('content')
<div class="inspection-page follow-up">
    <header class="inspection-heading inspection-heading--featured follow-up-banner">
        <div>
            <h1>Daftar tindak lanjut</h1>
            <p>Tinjau hasil verifikasi dan perbarui status pengajuan yang ditugaskan kepada Anda.</p>
        </div>
    </header>

    @unless($ready)
        <p class="inspection-notice" role="status">Daftar hanya bisa dibaca sampai migrasi tindak lanjut dijalankan.</p>
    @endunless

    @if($pengajuans->isEmpty() && ! $pengajuans->total())
        <section class="inspection-card inspection-empty">
            <h2>Belum ada pengajuan yang ditugaskan kepada Anda.</h2>
            <p>Pengajuan akan muncul di sini setelah Anda ditunjuk sebagai petugas.</p>
            @can('staff.permission', 'antrean.view')
                <a class="button" href="{{ route('pemerintah.antrean.index') }}">Lihat antrean pemeriksaan</a>
            @endcan
        </section>
    @else
        <section class="inspection-card" aria-labelledby="follow-up-list">
            <div class="inspection-card__heading">
                <h2 id="follow-up-list">Penugasan saya</h2>
                <span>{{ number_format($pengajuans->total(), 0, ',', '.') }} pengajuan</span>
            </div>
            <table class="inspection-table follow-up-table" aria-labelledby="follow-up-list" role="table">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col">Nomor pengajuan</th>
                        <th scope="col">Status</th>
                        <th scope="col">Verifikasi final</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach($pengajuans as $pengajuan)
                        @php
                            $ticket = $pengajuan->nomor_tiket ?: 'Pengajuan #'.$pengajuan->id;
                            $detailUrl = route('pemerintah.tindak-lanjut.show', $pengajuan);
                        @endphp
                        <tr role="row">
                            <th scope="row" role="rowheader">
                                <a class="inspection-ticket" href="{{ $detailUrl }}">{{ $ticket }}</a>
                                @if($pengajuan->status_diperbarui_pada)
                                    <span class="inspection-table__secondary">
                                        Diperbarui @include('pemerintah.tindak-lanjut.time', ['timestamp' => $pengajuan->status_diperbarui_pada])
                                    </span>
                                @endif
                            </th>
                            <td role="cell">
                                <span class="inspection-table__label" aria-hidden="true">Status</span>
                                <span class="inspection-badge" data-status="{{ $pengajuan->status_terkini }}">{{ ucfirst($pengajuan->status_terkini) }}</span>
                                @if($ready && $pengajuan->draf_id)
                                    <span class="inspection-table__secondary">Draf tersimpan</span>
                                @endif
                            </td>
                            <td role="cell">
                                <span class="inspection-table__label" aria-hidden="true">Verifikasi final</span>
                                @include('pemerintah.tindak-lanjut.outcome', ['outcome' => $outcomes->get($pengajuan->id)])
                            </td>
                            <td role="cell" class="inspection-table__action">
                                <a class="button" href="{{ $detailUrl }}" aria-label="Lihat detail {{ $ticket }}">
                                    Lihat detail
                                    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $pengajuans->links('pemerintah.inspection-queue.pagination', ['paginationLabel' => 'Halaman tindak lanjut']) }}
        </section>
    @endif
</div>
@endsection
