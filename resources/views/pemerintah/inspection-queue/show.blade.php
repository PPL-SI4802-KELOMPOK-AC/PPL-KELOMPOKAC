@extends('layouts.app')
@section('title', 'Detail Antrean Pemeriksaan | TerangDesa')
@section('body-class', 'admin-page')
@section('breadcrumb', 'Detail antrean')
@section('content')
    <p><a href="{{ route('pemerintah.antrean.index') }}">← Kembali ke antrean</a></p>
    <header class="page-heading"><p class="eyebrow">{{ $pengajuan->nomor_tiket ?: 'PENGAJUAN #'.$pengajuan->id }}</p><h1>Detail pengajuan</h1><p>Status: {{ ucfirst($pengajuan->status_terkini) }}</p></header>
    @if((int) $assignment?->staff_id === auth()->id() && auth()->user()->can('staff.permission', \App\Services\StaffPermissionCatalog::FOLLOW_UP))
        <p><a class="button" href="{{ route('pemerintah.tindak-lanjut.show', $pengajuan) }}">Buka tindak lanjut</a></p>
    @endif
    @if(session('status'))<div class="notice notice--success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="notice" role="alert">{{ $errors->first() }}</div>@endif
    <div class="panel" style="padding:1.5rem;margin-bottom:1rem"><h2>Informasi pengajuan</h2>
        <dl><dt>Pengusul</dt><dd>{{ $pengajuan->user?->name ?? 'Tidak tersedia' }}</dd>
            <dt>Status</dt><dd>{{ ucfirst($pengajuan->status_terkini) }}</dd>
            <dt>Lokasi</dt><dd>{{ $pengajuan->lokasi?->alamat_deskriptif ?? 'Belum tersedia' }}</dd>
            <dt>Bukti pendukung</dt><dd>{{ $pengajuan->bukti->count() }} berkas</dd></dl>
    </div>
    <section class="panel" style="padding:1.5rem"><h2>Penanggung jawab</h2>
        @if($assignment)<p>Petugas aktif: <strong>{{ $assignment->staff_name }}</strong></p>@else<p>Belum ada petugas yang ditugaskan.</p>@endif
        @if($canChange && auth()->user()->can('staff.permission', 'antrean.assign'))
            <form method="POST" action="{{ route('pemerintah.antrean.assign', $pengajuan) }}">@csrf @method('PUT')
                <label for="staff_id">Petugas Pemerintah aktif dan berizin</label>
                <select id="staff_id" name="staff_id" required><option value="">Pilih petugas</option>
                    @foreach($staff as $person)<option value="{{ $person->id }}" @selected(old('staff_id', $assignment?->staff_id) == $person->id)>{{ $person->name }}</option>@endforeach
                </select>
                <label for="initial_note">Catatan awal <span>(opsional)</span></label>
                <textarea id="initial_note" name="initial_note" rows="3" maxlength="2000">{{ old('initial_note', $assignment?->initial_note) }}</textarea>
                <button class="button button--primary" type="submit">{{ $assignment ? 'Simpan pengalihan' : 'Tugaskan petugas' }}</button>
            </form>
            @if($assignment)<form method="POST" action="{{ route('pemerintah.antrean.release', $pengajuan) }}" onsubmit="return confirm('Lepaskan penugasan petugas ini?')" style="margin-top:1rem">@csrf @method('DELETE')<button class="button" type="submit">Lepaskan penugasan</button></form>@endif
        @elseif(! $canChange)<p>Pengajuan telah mencapai verifikasi final atau tahap berikutnya. Penugasan tidak dapat dilepas.</p>@endif
    </section>
@endsection
