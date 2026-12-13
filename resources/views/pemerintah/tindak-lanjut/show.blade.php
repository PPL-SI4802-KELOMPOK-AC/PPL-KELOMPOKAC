@extends('layouts.app')
@section('title', 'Tindak lanjut pengajuan | TerangDesa')
@section('body-class', 'admin-page follow-up-page')
@section('breadcrumb', 'Tindak lanjut')

@section('content')
<div class="inspection-page follow-up">
    <header class="inspection-heading inspection-heading--featured follow-up-banner">
        <div>
            <a class="inspection-back" href="{{ route('pemerintah.tindak-lanjut.index') }}">
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24"><path d="M19 12H5m6-6-6 6 6 6"/></svg>
                Kembali ke daftar tindak lanjut
            </a>
            <h1>Tindak lanjut pengajuan</h1>
            <p class="inspection-ticket">{{ $pengajuan->nomor_tiket ?: 'Pengajuan #'.$pengajuan->id }}</p>
        </div>
    </header>

    @if(session('status'))
        <div class="inspection-notice" role="status">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="inspection-notice inspection-notice--error" role="alert" id="follow-up-error">{{ $errors->first() }}</div>
    @endif

    <div class="inspection-detail follow-up-detail">
        <section class="inspection-card" aria-labelledby="follow-up-action">
            <div class="inspection-card__heading">
                <h2 id="follow-up-action">
                    <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="8" y="2" width="8" height="4" rx="1.5"/><path d="M8 4H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2M8 14l3 3 5-6"/></svg>
                    Tindakan petugas
                </h2>
            </div>
            <div class="inspection-card__body">
                <dl class="inspection-facts follow-up-facts">
                    <div>
                        <dt>Status saat ini</dt>
                        <dd><span class="inspection-badge" data-status="{{ $pengajuan->status_terkini }}" dusk="status-pengajuan">{{ ucfirst($pengajuan->status_terkini) }}</span></dd>
                    </div>
                    <div>
                        <dt>Hasil verifikasi final</dt>
                        <dd>@include('pemerintah.tindak-lanjut.outcome')</dd>
                    </div>
                </dl>

                @if($terminal)
                    <p class="inspection-muted follow-up-end">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/></svg>
                        Alur tindak lanjut pengajuan ini sudah berakhir.
                    </p>
                @elseif($outcome === null)
                    <p class="inspection-muted">Hasil verifikasi final belum tersedia untuk pengajuan ini.</p>
                @elseif($actions === [])
                    <p class="inspection-muted">Tidak ada tindakan untuk status dan hasil verifikasi ini.</p>
                @else
                    @foreach($actions as $status => $label)
                        <form class="inspection-form" method="POST" action="{{ route('pemerintah.tindak-lanjut.store', $pengajuan) }}" dusk="form-tindak-lanjut">
                            @csrf
                            <input type="hidden" name="status_awal" value="{{ $pengajuan->status_terkini }}">
                            @if($status === 'ditolak')
                                <div class="inspection-field">
                                    <label for="alasan">Alasan penolakan (dapat dilihat pengusul)</label>
                                    <textarea name="alasan" id="alasan" rows="4" maxlength="2000" aria-required="true"
                                        @error('alasan') aria-invalid="true" aria-describedby="follow-up-error" @enderror>{{ old('alasan') }}</textarea>
                                </div>
                            @endif
                            <p class="inspection-muted">Tindakan ini langsung mengubah status menjadi <strong>{{ ucfirst($status) }}</strong>.</p>
                            <button type="submit" class="button {{ $status === 'ditolak' ? 'inspection-danger' : 'inspection-primary' }}" name="tindakan" value="{{ $status }}">{{ $label }}</button>
                        </form>
                    @endforeach
                @endif
            </div>
        </section>

        <section class="inspection-card" aria-labelledby="follow-up-history">
            <div class="inspection-card__heading">
                <h2 id="follow-up-history">
                    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 11a9 9 0 1 1 2.5 7M3 5v6h6m3-4v5l3 2"/></svg>
                    Riwayat tindak lanjut
                </h2>
                <span>{{ $history->count() }} perubahan</span>
            </div>
            <div class="inspection-card__body">
                <ol class="follow-up-timeline" dusk="riwayat-tindak-lanjut">
                    @forelse($history as $entry)
                        <li dusk="entri-tindak-lanjut" data-status="{{ $entry->status_baru }}">
                            <strong>{{ ucfirst($entry->status_sebelumnya) }} → {{ ucfirst($entry->status_baru) }}</strong>
                            <div class="follow-up-meta">
                                @include('pemerintah.tindak-lanjut.time', ['timestamp' => $entry->created_at, 'seconds' => true])
                                @if($entry->nama_petugas)
                                    <span>{{ $entry->nama_petugas }}</span>
                                @endif
                            </div>
                            @if(filled($entry->catatan))
                                <p class="inspection-note">{{ $entry->catatan }}</p>
                            @endif
                        </li>
                    @empty
                        <li class="inspection-muted">Belum ada perubahan status dari tindak lanjut.</li>
                    @endforelse
                </ol>
            </div>
        </section>
    </div>
</div>
@endsection
