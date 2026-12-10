@extends('layouts.app')

@section('title', ($draft ? 'Edit draf' : 'Buat laporan').' | TerangDesa')
@section('breadcrumb', 'Laporan')

@section('content')
<div class="report-page">
    <header class="report-heading"><div><p class="eyebrow">RUANG PEMERINTAH</p><h1>{{ $draft ? 'Edit draf laporan' : 'Buat laporan elektrifikasi' }}</h1><p>Atur periode dan cakupan sebelum melihat pratinjau.</p></div><a class="button" href="{{ $draft ? route('pemerintah.laporan.show', $draft) : route('pemerintah.laporan.index') }}">Kembali</a></header>
    @if($errors->any())<div class="report-errors" role="alert"><strong>Periksa kembali isian laporan.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <section class="report-panel" aria-labelledby="report-form-title">
        <div class="report-section-heading"><div><h2 id="report-form-title">{{ $draft ? 'Ubah kriteria draf' : 'Kriteria laporan' }}</h2><p>{{ $draft ? 'Perubahan belum disimpan. Lihat pratinjau sebelum memperbarui draf.' : 'Pratinjau tidak menyimpan data sampai kamu memilih Simpan sebagai draf.' }}</p></div></div>
        <form class="report-filter-form" method="GET" action="{{ route('pemerintah.laporan.preview') }}">
            @if($draft)<input type="hidden" name="draft_id" value="{{ $draft->id }}">@endif
            <div class="report-field report-field--wide"><label for="judul">Judul draf <span aria-hidden="true">*</span></label><input id="judul" name="judul" maxlength="150" required value="{{ old('judul', $filters['judul']) }}" placeholder="Contoh: Rekap elektrifikasi triwulan IV"></div>
            <div class="report-field"><label for="periode_awal">Periode awal <span aria-hidden="true">*</span></label><input id="periode_awal" name="periode_awal" type="date" required value="{{ old('periode_awal', $filters['periode_awal']) }}"></div>
            <div class="report-field"><label for="periode_akhir">Periode akhir <span aria-hidden="true">*</span></label><input id="periode_akhir" name="periode_akhir" type="date" required value="{{ old('periode_akhir', $filters['periode_akhir']) }}"></div>
            <div class="report-field"><label for="kabupaten">Kabupaten/kota</label><select id="kabupaten" name="kabupaten"><option value="">Semua kabupaten/kota</option>@foreach($districts as $code => $name)<option value="{{ $code }}" @selected((string) old('kabupaten', $filters['kabupaten']) === (string) $code)>{{ $name }}</option>@endforeach</select></div>
            <div class="report-field"><label for="status_filter">Status pengajuan</label><select id="status_filter" name="status_filter"><option value="">Semua status</option>@foreach($statuses as $code => $name)<option value="{{ $code }}" @selected((string) old('status_filter', $filters['status_filter']) === (string) $code)>{{ $name }}</option>@endforeach</select><small>Memakai status terkini saat laporan dibuat.</small></div>
            <div class="report-form-actions"><button class="button button--primary" type="submit">Tampilkan pratinjau</button></div>
        </form>
    </section>
</div>
@endsection
