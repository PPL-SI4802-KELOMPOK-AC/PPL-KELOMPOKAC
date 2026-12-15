@extends('layouts.app')
@section('title', 'Hasil Verifikasi | TerangDesa')
@section('body-class', 'admin-page')
@section('breadcrumb', 'Hasil verifikasi')

@section('content')
<div class="inspection-page">
    <header class="inspection-heading inspection-heading--featured">
        <div>
            <a class="inspection-back" href="{{ route('pemerintah.verifikasi.index') }}"><span aria-hidden="true">&larr;</span> Kembali ke pekerjaan verifikasi</a>
            <h1>Verifikasi pengajuan</h1>
            <p class="inspection-ticket">{{ $submission->nomor_tiket ?: 'Pengajuan #'.$submission->id }}</p>
        </div>
    </header>

    @if(session('status'))
        <div class="inspection-notice" role="status">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="inspection-notice inspection-notice--error" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="inspection-detail inspection-detail--verification">
        <div class="inspection-detail__context">
            @include('pemerintah.verification.location-map')

            <section class="inspection-card" aria-labelledby="verification-information">
                <div class="inspection-card__heading">
                    <h2 id="verification-information">Informasi pengajuan</h2>
                    <span class="inspection-badge" data-status="{{ $submission->status_terkini }}">{{ ucfirst($submission->status_terkini) }}</span>
                </div>
                <div class="inspection-card__body">
                    <dl class="inspection-facts inspection-facts--columns">
                        <div><dt>Pengusul</dt><dd>{{ $submission->user?->name ?? 'Tidak tersedia' }}</dd></div>
                        <div><dt>Lokasi</dt><dd>{{ $submission->lokasi?->alamat_deskriptif ?? 'Lokasi tidak tersedia' }}</dd></div>
                        @if(filled($submission->assignment_note))
                            <div class="inspection-facts__wide"><dt>Catatan awal koordinator</dt><dd class="inspection-note">{{ $submission->assignment_note }}</dd></div>
                        @endif
                    </dl>

                    @include('pemerintah.verification.evidence-gallery')
                </div>
            </section>
        </div>

        @if($result?->is_final)
            <section class="inspection-card inspection-verdict" aria-labelledby="verification-result">
                <div class="inspection-card__heading">
                    <h2 id="verification-result">Hasil telah difinalkan</h2>
                    <span class="inspection-badge" data-status="{{ $result->outcome }}">{{ $result->outcome === 'layak' ? 'Layak' : 'Tidak layak' }}</span>
                </div>
                <div class="inspection-card__body">
                    <dl class="inspection-facts">
                        <div><dt>Alasan</dt><dd class="inspection-note">{{ $result->reason ?: 'Tidak ada alasan.' }}</dd></div>
                        <div><dt>Verifikator</dt><dd>{{ $result->finalizer_name ?? 'Tidak tersedia' }}</dd></div>
                        <div>
                            <dt>Difinalkan pada</dt>
                            <dd>{{ \Illuminate\Support\Carbon::parse($result->finalized_at)->locale('id')->translatedFormat('d M Y, H:i') }}</dd>
                        </div>
                    </dl>
                    @can('staff.permission', \App\Services\StaffPermissionCatalog::FOLLOW_UP)
                        <div class="inspection-actions">
                            <a class="button inspection-primary" href="{{ route('pemerintah.tindak-lanjut.show', $submission) }}">Buka tindak lanjut</a>
                        </div>
                    @endcan
                </div>
            </section>
        @elseif($canManage)
            <section class="inspection-card inspection-verdict" aria-labelledby="verification-result">
                <div class="inspection-card__heading">
                    <h2 id="verification-result">Hasil pemeriksaan</h2>
                    @if($result)
                        <span class="inspection-badge">Draf</span>
                    @endif
                </div>
                <div class="inspection-card__body">
                    <form class="inspection-form" method="POST" action="{{ route('pemerintah.verifikasi.save', $submission->id) }}"
                        onsubmit="return !event.submitter?.hasAttribute('formaction') || window.confirm('Finalkan hasil verifikasi? Hasil final tidak dapat diubah.')">
                        @csrf
                        @method('PUT')
                        <div class="inspection-field">
                            <label for="outcome">Hasil</label>
                            <select id="outcome" name="outcome">
                                <option value="">Pilih hasil (boleh dikosongkan pada draf)</option>
                                <option value="layak" @selected(old('outcome', $result->outcome ?? '') === 'layak')>Layak</option>
                                <option value="tidak_layak" @selected(old('outcome', $result->outcome ?? '') === 'tidak_layak')>Tidak layak</option>
                            </select>
                        </div>
                        <div class="inspection-field">
                            <label for="reason">Alasan <span>(wajib untuk hasil tidak layak)</span></label>
                            <textarea id="reason" name="reason" rows="4" maxlength="4000">{{ old('reason', $result->reason ?? '') }}</textarea>
                        </div>
                        <div class="inspection-field">
                            <label for="notes">Catatan pemeriksaan <span>(opsional)</span></label>
                            <textarea id="notes" name="notes" rows="4" maxlength="4000">{{ old('notes', $result->notes ?? '') }}</textarea>
                        </div>
                        <div class="inspection-actions">
                            <button class="button" type="submit">Simpan draf</button>
                            <button class="button inspection-primary" type="submit" formaction="{{ route('pemerintah.verifikasi.finalize', $submission->id) }}" formmethod="POST">Finalkan hasil</button>
                            @if($result)
                                <button class="button inspection-danger" type="submit" form="delete-verification-draft">Hapus draf</button>
                            @endif
                        </div>
                    </form>
                    @if($result)
                        <form id="delete-verification-draft" method="POST" action="{{ route('pemerintah.verifikasi.draft.delete', $submission->id) }}"
                            onsubmit="return window.confirm('Hapus draf hasil verifikasi ini?')">
                            @csrf
                            @method('DELETE')
                        </form>
                    @endif
                </div>
            </section>
        @endif
    </div>
</div>
@endsection
