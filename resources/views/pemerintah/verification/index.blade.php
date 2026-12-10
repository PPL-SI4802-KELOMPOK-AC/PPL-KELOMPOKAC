@extends('layouts.app')
@section('title', 'Pekerjaan Verifikasi | TerangDesa')
@section('body-class', 'admin-page')
@section('breadcrumb', 'Pekerjaan verifikasi')

@section('content')
<div class="inspection-page">
    <header class="inspection-heading inspection-heading--featured">
        <div>
            <h1>Pekerjaan verifikasi</h1>
            <p>Tinjau pengajuan yang ditugaskan kepada Anda dan simpan hasil pemeriksaannya.</p>
        </div>
    </header>

    @if($jobs->isEmpty())
        <section class="inspection-card inspection-empty">
            <h2>Belum ada pekerjaan</h2>
            <p>Pengajuan akan muncul di sini setelah ditugaskan kepada Anda.</p>
            @can('staff.permission', 'antrean.view')
                <a class="button" href="{{ route('pemerintah.antrean.index') }}">Lihat antrean pemeriksaan</a>
            @endcan
        </section>
    @else
        <section class="inspection-card" aria-labelledby="verification-list-title">
            <div class="inspection-card__heading">
                <h2 id="verification-list-title">Daftar pekerjaan</h2>
                <span>{{ number_format($jobs->count(), 0, ',', '.') }} pekerjaan aktif</span>
            </div>
            <div class="inspection-table-scroll" role="region" aria-labelledby="verification-list-title" tabindex="0">
                <table class="inspection-table inspection-table--verification" role="table">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th scope="col">Nomor pengajuan</th>
                            <th scope="col">Lokasi</th>
                            <th scope="col">Status</th>
                            <th scope="col">Draf terakhir</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @foreach($jobs as $job)
                            <tr role="row">
                                <th scope="row" role="rowheader" class="inspection-ticket">{{ $job->nomor_tiket ?: 'Pengajuan #'.$job->id }}</th>
                                <td role="cell" class="inspection-table__location">
                                    <span class="inspection-table__label" aria-hidden="true">Lokasi</span>
                                    {{ $job->alamat_deskriptif ?: 'Lokasi belum tersedia' }}
                                </td>
                                <td role="cell">
                                    <span class="inspection-table__label" aria-hidden="true">Status</span>
                                    <span class="inspection-badge" data-status="{{ $job->status_terkini }}">{{ ucfirst($job->status_terkini) }}</span>
                                </td>
                                <td role="cell" class="inspection-date">
                                    <span class="inspection-table__label" aria-hidden="true">Draf terakhir</span>
                                    {{ $job->saved_at ? \Illuminate\Support\Carbon::parse($job->saved_at)->locale('id')->translatedFormat('d M Y, H:i') : 'Belum ada' }}
                                </td>
                                <td role="cell" class="inspection-table__action">
                                    <a class="button" href="{{ route('pemerintah.verifikasi.show', $job->id) }}">Buka pekerjaan</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
@endsection
