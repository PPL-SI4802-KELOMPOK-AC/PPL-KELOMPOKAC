@extends('layouts.app')
@section('title', 'Detail Antrean Pemeriksaan | TerangDesa')
@section('body-class', 'admin-page')
@section('breadcrumb', 'Detail antrean')

@section('content')
@php($canFollowUp = (int) $assignment?->staff_id === auth()->id() && auth()->user()->can('staff.permission', \App\Services\StaffPermissionCatalog::FOLLOW_UP))
<div class="inspection-page">
    <header class="inspection-heading">
        <div>
            <a class="inspection-back" href="{{ route('pemerintah.antrean.index') }}"><span aria-hidden="true">&larr;</span> Kembali ke antrean</a>
            <h1>Detail pengajuan</h1>
            <p class="inspection-ticket">{{ $pengajuan->nomor_tiket ?: 'Pengajuan #'.$pengajuan->id }}</p>
        </div>
        @if($canOpenVerification || $canFollowUp)
            <div class="inspection-actions">
                @if($canOpenVerification)
                    <a class="button" href="{{ route('pemerintah.verifikasi.show', $pengajuan->id) }}">Buka verifikasi</a>
                @endif
                @if($canFollowUp)
                    <a class="button" href="{{ route('pemerintah.tindak-lanjut.show', $pengajuan) }}">Buka tindak lanjut</a>
                @endif
            </div>
        @endif
    </header>

    @if(session('status'))
        <div class="inspection-notice" role="status">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="inspection-notice inspection-notice--error" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="inspection-detail">
        <section class="inspection-card" aria-labelledby="submission-information">
            <div class="inspection-card__heading">
                <h2 id="submission-information">Informasi pengajuan</h2>
                <span class="inspection-badge" data-status="{{ $pengajuan->status_terkini }}">{{ ucfirst($pengajuan->status_terkini) }}</span>
            </div>
            <div class="inspection-card__body">
                <dl class="inspection-facts">
                    <div><dt>Pengusul</dt><dd>{{ $pengajuan->user?->name ?? 'Tidak tersedia' }}</dd></div>
                    <div><dt>Lokasi</dt><dd>{{ $pengajuan->lokasi?->alamat_deskriptif ?? 'Belum tersedia' }}</dd></div>
                </dl>
                @include('pemerintah.inspection-queue.evidence', ['submission' => $pengajuan, 'evidenceAssignment' => $assignment])
            </div>
        </section>

        <section class="inspection-card" aria-labelledby="assignment-heading">
            <div class="inspection-card__heading">
                <h2 id="assignment-heading">Penanggung jawab</h2>
            </div>
            <div class="inspection-card__body">
                @if($assignment)
                    <dl class="inspection-facts">
                        <div><dt>Petugas aktif</dt><dd>{{ $assignment->staff_name }}</dd></div>
                    </dl>
                @else
                    <p class="inspection-badge" data-status="unassigned">Belum ditugaskan</p>
                @endif

                @if($canManageAssignment)
                    @include('pemerintah.inspection-queue.assignment-form', ['submission' => $pengajuan, 'currentAssignment' => $assignment])
                @elseif(! $canChange)
                    <p class="inspection-muted">Pengajuan telah mencapai verifikasi final atau tahap berikutnya. Penugasan tidak dapat dilepas.</p>
                @endif
            </div>
        </section>
    </div>
</div>
@endsection
