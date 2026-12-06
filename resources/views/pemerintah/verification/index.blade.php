@extends('layouts.app')
@section('title', 'Pekerjaan Verifikasi | TerangDesa')
@section('body-class', 'admin-page')
@section('breadcrumb', 'Pekerjaan verifikasi')
@section('content')
    <section class="page-intro"><div><h1>Pekerjaan verifikasi</h1><p>Pengajuan yang ditugaskan kepada Anda dan masih menunggu hasil final.</p></div></section>
    @if($jobs->isEmpty())
        <section class="panel" style="padding:1.5rem"><h2>Belum ada pekerjaan</h2><p>Tidak ada pengajuan yang ditugaskan kepada Anda saat ini.</p></section>
    @else
        <div class="panel table-scroll" role="region" aria-label="Daftar pekerjaan verifikasi" tabindex="0"><table class="region-table"><thead><tr><th>Pengajuan</th><th>Lokasi</th><th>Status</th><th>Draf terakhir</th><th></th></tr></thead><tbody>
            @foreach($jobs as $job)<tr>
                <td><strong>{{ $job->nomor_tiket ?: 'Pengajuan #'.$job->id }}</strong></td><td>{{ $job->alamat_deskriptif ?: 'Lokasi belum tersedia' }}</td>
                <td><span class="condition-badge">{{ ucfirst($job->status_terkini) }}</span></td>
                <td>{{ $job->saved_at ? \Illuminate\Support\Carbon::parse($job->saved_at)->locale('id')->translatedFormat('d M Y, H:i') : 'Belum ada' }}</td>
                <td><a class="button" href="{{ route('pemerintah.verifikasi.show', $job->id) }}">Buka pekerjaan</a></td>
            </tr>@endforeach
        </tbody></table></div>
    @endif
@endsection
