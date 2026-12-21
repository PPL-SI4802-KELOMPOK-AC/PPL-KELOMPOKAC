@extends('layouts.app')

@section('title', 'Progres elektrifikasi | TerangDesa')
@section('breadcrumb', 'Progres elektrifikasi')

@section('content')
<div class="progress-page" data-progress-page
    data-list-url="{{ route('progres.data') }}"
    data-base-url="{{ route('progres.store') }}"
    data-detail-url="{{ url('/pemerintah/progres-elektrifikasi/data') }}"
    data-submission-url="{{ url('/pemerintah/progres-elektrifikasi/wilayah') }}"
    data-csrf="{{ csrf_token() }}">
    <header class="progress-heading">
        <div><p class="eyebrow">RUANG PEMERINTAH</p><h1>Progres elektrifikasi</h1>
            <p>Catat perkembangan penanganan per wilayah dan lihat riwayat yang sudah difinalkan.</p></div>
        <button class="button button--primary" type="button" data-new-progress disabled>＋ Catat progres</button>
    </header>

    <section class="progress-overview" aria-labelledby="progress-overview-title">
        <h2 id="progress-overview-title">Seluruh wilayah <small>Progres final sampai hari ini (WIB)</small></h2>
        <dl aria-live="polite" data-summary>
            <div><dt>Wilayah dalam penanganan</dt><dd data-total="active">—</dd></div>
            <div><dt>Wilayah selesai</dt><dd data-total="completed">—</dd></div>
            <div><dt>Total KK terlayani</dt><dd data-total="served">—</dd></div>
        </dl>
    </section>

    <div class="progress-note" role="note"><strong>Catatan angka KK</strong>
        <span>Capaian KK terlayani dicatat tersendiri. Data KK terdampak pada wilayah tidak digunakan sebagai sasaran program.</span>
    </div>

    <div class="progress-layout">
        <aside class="progress-region-panel panel" aria-label="Daftar wilayah progres">
            <div class="progress-panel-heading"><div><h2>Wilayah</h2><p data-region-count>Memuat data wilayah…</p></div></div>
            <label class="progress-search-label" for="progress-search">Cari wilayah</label>
            <input id="progress-search" class="progress-search" type="search" maxlength="150" placeholder="Nama desa atau alamat" data-search>
            <div class="progress-region-list" data-region-list aria-live="polite"></div>
            <div class="progress-pagination"><button class="button" data-prev type="button" disabled>Sebelumnya</button><span data-page>1</span><button class="button" data-next type="button" disabled>Berikutnya</button></div>
        </aside>

        <section class="progress-detail panel" aria-live="polite" data-detail>
            <div class="progress-empty"><span aria-hidden="true">⌖</span><h2>Pilih wilayah</h2><p>Pilih wilayah di samping untuk melihat kronologi dan mengelola catatan progresnya.</p></div>
        </section>
    </div>
    <div class="progress-toast" data-toast role="status" aria-live="polite" hidden></div>
</div>
@endsection
