@extends('layouts.app')

@section('title', 'Prioritas wilayah | TerangDesa')
@section('breadcrumb', 'Prioritas wilayah')
@section('body-class', 'admin-page pbi20-page')

@section('content')
    <link rel="stylesheet" href="{{ asset('pbi20/kandidat-prioritas.css') }}">

    <div class="pbi20" data-pbi20
         data-list="{{ route('pemerintah.kandidat-prioritas.index') }}"
         data-search="{{ route('pemerintah.kandidat-prioritas.wilayah') }}"
         data-store="{{ route('pemerintah.kandidat-prioritas.store') }}"
         data-history="{{ route('pemerintah.kandidat-prioritas.riwayat') }}"
         data-csrf="{{ csrf_token() }}">
        <div class="page-intro pbi20-intro">
            <div>
                <h1>Dahulukan kebutuhan yang paling mendesak</h1>
                <p>Perbandingan indikator wilayah untuk membantu penelaahan prioritas.</p>
            </div>
            <div class="pbi20-toolbar">
                <button class="button" type="button" data-open-history disabled>Riwayat aktivitas</button>
                <button class="button button--primary" type="button" data-open-add disabled>Tambah wilayah</button>
            </div>
        </div>

        <div class="pbi20-notice pbi20-banner">
            <span class="pbi20-info-icon" aria-hidden="true">i</span>
            <span>Urutan kandidat ditetapkan secara manual oleh petugas Pemerintah. Indikator digunakan sebagai bahan pertimbangan.</span>
        </div>
        <noscript><p class="pbi20-notice">Aktifkan JavaScript untuk memuat dan mengelola kandidat.</p></noscript>

        <section class="pbi20-summary" aria-label="Ringkasan kandidat">
            <article class="panel pbi20-card">
                <span class="pbi20-card-icon">@include('admin.partials.icon', ['name' => 'grid'])</span>
                <p>Wilayah dibandingkan</p>
                <strong data-total>—</strong>
                <small>Daftar kandidat bersama</small>
            </article>
            <article class="panel pbi20-card">
                <span class="pbi20-card-icon">@include('admin.partials.icon', ['name' => 'users'])</span>
                <p>KK belum berlistrik di lima prioritas teratas</p>
                <strong data-top-kk>—</strong>
                <small data-top-kk-caption>Menurut urutan manual</small>
            </article>
            <article class="panel pbi20-card">
                <span class="pbi20-card-icon">@include('admin.partials.icon', ['name' => 'sun'])</span>
                <p>Prioritas pertama</p>
                <strong data-first>—</strong>
                <small data-first-code hidden></small>
            </article>
        </section>

        <section class="panel pbi20-list" aria-labelledby="pbi20-list-title">
            <header class="pbi20-panel-heading">
                <h2 id="pbi20-list-title">Indikator kebutuhan wilayah</h2>
                <button class="button" type="button" data-reload disabled>Muat ulang</button>
            </header>
            <div class="pbi20-filters pbi20-candidate-search">
                <div class="field pbi20-autocomplete" data-autocomplete>
                    <label for="pbi20-filter-name">Wilayah</label>
                    <div class="pbi20-autocomplete-field">
                        <input id="pbi20-filter-name" type="search" placeholder="Cari nama atau kode"
                               role="combobox" aria-autocomplete="list" aria-expanded="false"
                               aria-controls="pbi20-region-options" autocomplete="off" data-filter-name>
                        <button class="pbi20-clear-region" type="button" aria-label="Hapus pilihan wilayah"
                                title="Tampilkan semua wilayah" data-clear-region hidden>×</button>
                        <div class="pbi20-autocomplete-popup" data-region-popup hidden>
                            <p role="status" data-region-status hidden></p>
                            <ul id="pbi20-region-options" role="listbox" aria-label="Wilayah kandidat" data-region-options></ul>
                        </div>
                    </div>
                </div>
            </div>
            <div class="pbi20-filters" role="group" aria-label="Filter kandidat">
                <div class="field">
                    <label for="pbi20-filter-district">Kabupaten/Kota</label>
                    <select id="pbi20-filter-district" data-filter-district>
                        <option value="">Semua kabupaten/kota</option>
                    </select>
                </div>
                <div class="field">
                    <label for="pbi20-filter-condition">Kondisi wilayah</label>
                    <select id="pbi20-filter-condition" data-filter-condition>
                        <option value="">Semua kondisi wilayah</option>
                    </select>
                </div>
                <div class="field">
                    <label for="pbi20-list-order">Urutan</label>
                    <select id="pbi20-list-order" data-list-order>
                        <option value="manual">Prioritas manual</option>
                        <option value="unserved">KK belum berlistrik terbanyak</option>
                    </select>
                </div>
            </div>
            <p class="pbi20-feedback" role="status" data-list-status>Memuat daftar kandidat…</p>
            <p class="pbi20-feedback pbi20-error" role="alert" data-list-error hidden></p>
            <p class="pbi20-feedback" role="status" data-success hidden></p>
            <div class="pbi20-table-wrap" role="region" aria-label="Tabel kandidat prioritas" tabindex="0" data-table hidden>
                <table class="pbi20-table" aria-describedby="pbi20-table-source">
                    <thead><tr>
                        <th scope="col">Peringkat</th>
                        <th scope="col">Wilayah</th>
                        <th scope="col">Kabupaten</th>
                        <th scope="col">Belum listrik</th>
                        <th scope="col">Kecamatan</th>
                        <th scope="col">Jumlah pengajuan</th>
                        <th scope="col">Tindakan</th>
                    </tr></thead>
                    <tbody data-rows></tbody>
                </table>
            </div>
            <nav class="pbi20-pagination" aria-label="Halaman kandidat" data-list-pagination hidden>
                <span data-page-label></span>
                <div>
                    <button class="button" type="button" data-prev>Sebelumnya</button>
                    <button class="button" type="button" data-next>Berikutnya</button>
                </div>
            </nav>
            <footer class="pbi20-source" id="pbi20-table-source">
                Angka KK belum berlistrik berasal dari dataset acuan 2024. Tanda — berarti data belum tersedia.
                Filter Kabupaten/Kota, Kondisi Wilayah, dan urutan berdasarkan KK berlaku pada halaman ini.
            </footer>
        </section>

        <dialog class="pbi20-dialog" aria-labelledby="pbi20-add-title" data-add-dialog>
            <div class="pbi20-dialog-heading">
                <h2 id="pbi20-add-title">Tambah wilayah</h2>
                <button class="button" type="button" data-close>Tutup</button>
            </div>
            <form class="pbi20-search" data-search-form>
                <div class="field">
                    <label for="pbi20-search">Cari wilayah</label>
                    <input id="pbi20-search" name="q" type="search" maxlength="150" placeholder="Nama wilayah, kecamatan, atau kabupaten/kota" autofocus>
                </div>
                <button class="button" type="submit">Cari</button>
            </form>
            <p class="pbi20-feedback" role="status" data-search-status hidden></p>
            <p class="pbi20-feedback pbi20-error" role="alert" data-search-error hidden></p>
            <form class="pbi20-form" data-add-form>
                <fieldset class="pbi20-options" data-options hidden>
                    <legend>Pilih wilayah</legend>
                    <div data-search-results></div>
                </fieldset>
                <nav class="pbi20-pagination" aria-label="Halaman hasil pencarian" data-search-pagination hidden>
                    <span data-page-label></span>
                    <div>
                        <button class="button" type="button" data-prev>Sebelumnya</button>
                        <button class="button" type="button" data-next>Berikutnya</button>
                    </div>
                </nav>
                <p class="pbi20-feedback" role="status" data-add-selection hidden></p>
                <div class="field">
                    <label for="pbi20-add-note">Catatan pertimbangan (opsional)</label>
                    <textarea id="pbi20-add-note" name="catatan_pertimbangan" rows="3" maxlength="2000"></textarea>
                </div>
                <p class="pbi20-feedback pbi20-error" role="alert" data-add-error hidden></p>
                <div class="pbi20-form-actions">
                    <button class="button button--primary" type="submit" disabled>Tambahkan kandidat</button>
                </div>
            </form>
        </dialog>

        <dialog class="pbi20-dialog pbi20-detail-dialog" aria-labelledby="pbi20-detail-title" data-detail-dialog>
            <div class="pbi20-dialog-heading">
                <h2 id="pbi20-detail-title">Detail kandidat wilayah</h2>
                <button class="button" type="button" data-close autofocus>Tutup</button>
            </div>
            <p class="pbi20-feedback" role="status" data-detail-status hidden></p>
            <p class="pbi20-feedback pbi20-error" role="alert" data-detail-error hidden></p>
            <div data-detail-content hidden>
                <p class="pbi20-notice" data-missing hidden>Data master wilayah tidak tersedia. Nama dan kode diambil dari snapshot kandidat.</p>
                <div class="pbi20-detail-columns">
                    <section class="pbi20-detail-card" aria-labelledby="pbi20-identity-title">
                        <h3 id="pbi20-identity-title">Identitas Wilayah</h3>
                        <dl class="pbi20-indicators" data-identity-values></dl>
                    </section>
                    <section class="pbi20-detail-card" aria-labelledby="pbi20-needs-title">
                        <h3 id="pbi20-needs-title">Data Prioritas</h3>
                        <dl class="pbi20-indicators pbi20-detail-needs" data-needs-values></dl>
                    </section>
                </div>
                <section class="pbi20-detail-card" aria-labelledby="pbi20-photos-title">
                    <div class="pbi20-photo-heading">
                        <h3 id="pbi20-photos-title">Dokumentasi Kondisi Wilayah</h3>
                        <span class="pbi20-photo-count" data-photo-count hidden></span>
                    </div>
                    <p class="pbi20-detail-message" role="status" data-photo-status></p>
                    <button class="button" type="button" data-photo-retry hidden>Coba lagi</button>
                    <div class="pbi20-photo-grid" data-photo-grid></div>
                    <nav class="pbi20-pagination" aria-label="Halaman dokumentasi foto" data-photo-pagination hidden>
                        <span data-page-label></span>
                        <div>
                            <button class="button" type="button" data-prev>Sebelumnya</button>
                            <button class="button" type="button" data-next>Berikutnya</button>
                        </div>
                    </nav>
                </section>
                <section class="pbi20-detail-card" aria-labelledby="pbi20-submission-title" data-submissions hidden>
                    <h3 id="pbi20-submission-title">Pengajuan Terkait Menurut Status</h3>
                    <p class="pbi20-feedback" role="status" data-submission-warning hidden></p>
                    <dl class="pbi20-indicators" data-submission-values></dl>
                </section>
                <section class="pbi20-detail-card" aria-labelledby="pbi20-notes-title">
                    <h3 id="pbi20-notes-title">Catatan Pertimbangan</h3>
                    <div class="pbi20-note-read" data-note-read hidden>
                        <p data-note-text></p>
                        <button class="button" type="button" data-switch-edit>Edit catatan</button>
                    </div>
                    <form class="pbi20-form pbi20-note-form" data-note-form hidden>
                        <div class="field">
                            <label for="pbi20-edit-note">Catatan pertimbangan</label>
                            <textarea id="pbi20-edit-note" name="catatan_pertimbangan" rows="4" maxlength="2000"></textarea>
                        </div>
                        <p class="pbi20-feedback pbi20-error" role="alert" data-note-error hidden></p>
                        <div class="pbi20-form-actions">
                            <button class="button button--primary" type="submit">Simpan catatan</button>
                        </div>
                    </form>
                </section>
            </div>
        </dialog>

        <dialog class="pbi20-dialog pbi20-remove-dialog" aria-labelledby="pbi20-remove-title"
                aria-describedby="pbi20-remove-description" data-remove-dialog>
            <div class="pbi20-dialog-heading">
                <h2 id="pbi20-remove-title">Keluarkan kandidat</h2>
            </div>
            <p id="pbi20-remove-description">
                Keluarkan <strong data-remove-name></strong> dari daftar prioritas?
                Data master wilayah, pengajuan, dan riwayat aktivitas tetap tersimpan.
            </p>
            <p class="pbi20-feedback pbi20-error" role="alert" data-remove-error hidden></p>
            <form class="pbi20-form-actions pbi20-toolbar" data-remove-form>
                <button class="button" type="button" data-close autofocus>Batal</button>
                <button class="button pbi20-danger-button" type="submit">Keluarkan kandidat</button>
            </form>
        </dialog>

        <dialog class="pbi20-dialog pbi20-history-dialog" aria-labelledby="pbi20-history-title" data-history-dialog>
            <div class="pbi20-dialog-heading">
                <h2 id="pbi20-history-title">Riwayat aktivitas</h2>
                <button class="button" type="button" data-close autofocus>Tutup</button>
            </div>
            <div class="pbi20-toolbar pbi20-history-filter" data-history-filter hidden>
                <span data-history-name></span>
                <button class="button" type="button" data-history-all>Semua aktivitas</button>
            </div>
            <p class="pbi20-feedback" role="status" data-history-status hidden></p>
            <p class="pbi20-feedback pbi20-error" role="alert" data-history-error hidden></p>
            <button class="button" type="button" data-history-retry hidden>Coba lagi</button>
            <ol class="pbi20-history-list" data-history-rows></ol>
            <nav class="pbi20-pagination" aria-label="Halaman riwayat aktivitas" data-history-pagination hidden>
                <span data-page-label></span>
                <div>
                    <button class="button" type="button" data-prev>Sebelumnya</button>
                    <button class="button" type="button" data-next>Berikutnya</button>
                </div>
            </nav>
        </dialog>
    </div>

    <script type="module" src="{{ asset('pbi20/kandidat-prioritas.js') }}"></script>
@endsection
