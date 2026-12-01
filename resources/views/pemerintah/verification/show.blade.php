@extends('layouts.app')
@section('title', 'Hasil Verifikasi | TerangDesa')
@section('body-class', 'admin-page')
@section('breadcrumb', 'Hasil verifikasi')
@section('content')
    <p><a href="{{ route('pemerintah.verifikasi.index') }}">← Kembali ke pekerjaan verifikasi</a></p>
    <section class="page-intro"><div><p class="eyebrow">{{ $submission->nomor_tiket ?: 'PENGAJUAN #'.$submission->id }}</p><h1>Verifikasi pengajuan</h1><p>Status: {{ ucfirst($submission->status_terkini) }}</p></div></section>
    @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="notice is-error" role="alert">{{ $errors->first() }}</div>@endif
    <section class="panel" style="padding:1.5rem;margin-bottom:1rem"><h2>Data yang ditugaskan untuk diverifikasi</h2>
        <dl><dt>Pengusul</dt><dd>{{ $submission->user?->name ?? 'Tidak tersedia' }}</dd><dt>Lokasi</dt><dd>{{ $submission->lokasi?->alamat_deskriptif ?? 'Lokasi tidak tersedia' }}</dd><dt>Catatan awal koordinator</dt><dd>{{ $assignment->initial_note ?: 'Tidak ada catatan awal.' }}</dd></dl>
        <h3>Bukti pendukung ({{ $submission->bukti->count() }})</h3>
        @if($submission->bukti->isEmpty())<p>Tidak ada bukti pendukung.</p>@else<ul>
            @foreach($submission->bukti as $evidence)<li><a href="{{ route('pemerintah.verifikasi.evidence', [$submission->id, $evidence->id]) }}" rel="noreferrer">{{ $evidence->nama_file_asli }}</a> <span class="form-help">{{ $evidence->keterangan ?: 'Buka bukti secara aman' }}</span></li>@endforeach
        </ul>@endif
    </section>
    @if($result?->is_final)
        <section class="panel" style="padding:1.5rem"><h2>Hasil telah difinalkan</h2><p>Hasil: <strong>{{ $result->outcome === 'layak' ? 'Layak' : 'Tidak layak' }}</strong></p><p>Alasan: {{ $result->reason ?: 'Tidak ada alasan.' }}</p><p>Difinalkan pada {{ \Illuminate\Support\Carbon::parse($result->finalized_at)->locale('id')->translatedFormat('d M Y, H:i') }}.</p></section>
    @elseif($canManage)
        <section class="panel" style="padding:1.5rem"><h2>Hasil pemeriksaan</h2>
            <form method="POST" action="{{ route('pemerintah.verifikasi.save', $submission->id) }}">@csrf @method('PUT')
                <label for="outcome">Hasil</label><select id="outcome" name="outcome"><option value="">Pilih hasil (boleh dikosongkan pada draf)</option><option value="layak" @selected(old('outcome', $result->outcome ?? '') === 'layak')>Layak</option><option value="tidak_layak" @selected(old('outcome', $result->outcome ?? '') === 'tidak_layak')>Tidak layak</option></select>
                <label for="reason">Alasan <span>(wajib untuk hasil tidak layak)</span></label><textarea id="reason" name="reason" rows="4" maxlength="4000">{{ old('reason', $result->reason ?? '') }}</textarea>
                <label for="notes">Catatan pemeriksaan <span>(opsional)</span></label><textarea id="notes" name="notes" rows="4" maxlength="4000">{{ old('notes', $result->notes ?? '') }}</textarea>
                <div style="display:flex;gap:.75rem;flex-wrap:wrap;margin-top:1rem"><button class="button" type="submit">Simpan draf</button><button class="button button--primary" type="submit" formaction="{{ route('pemerintah.verifikasi.finalize', $submission->id) }}" formmethod="POST">Finalkan hasil</button></div>
            </form>
        </section>
    @endif
@endsection
