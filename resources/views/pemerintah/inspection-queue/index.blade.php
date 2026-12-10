@extends('layouts.app')
@section('title', 'Antrean Pemeriksaan | TerangDesa')
@section('body-class', 'admin-page')
@section('breadcrumb', 'Antrean pemeriksaan')

@section('content')
@php($queueQuery = array_filter($filters, fn ($value) => $value !== '') + ($pengajuans->currentPage() > 1 ? ['page' => $pengajuans->currentPage()] : []))
<div class="inspection-page" data-inspection-queue>
    <header class="inspection-heading inspection-heading--featured">
        <div>
            <h1>Antrean pemeriksaan</h1>
            <p>Tinjau pengajuan dan tentukan petugas penanggung jawabnya.</p>
        </div>
        @can('staff.permission', \App\Services\StaffPermissionCatalog::FOLLOW_UP)
            <a class="button" href="{{ route('pemerintah.tindak-lanjut.index') }}">Daftar tindak lanjut</a>
        @endcan
    </header>

    @if(! $selected && session('status'))
        <div class="inspection-notice" role="status">{{ session('status') }}</div>
    @endif
    @if(! $selected && $errors->any())
        <div class="inspection-notice inspection-notice--error" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="inspection-queue">
        <section class="inspection-card" aria-labelledby="inspection-list-title">
            <div class="inspection-card__heading">
                <h2 id="inspection-list-title">Daftar pengajuan</h2>
                <span>{{ number_format($pengajuans->total(), 0, ',', '.') }} pengajuan</span>
            </div>
            <form class="inspection-filters" method="GET" action="{{ route('pemerintah.antrean.index') }}">
                <div class="inspection-field inspection-filters__search">
                    <label for="inspection-search">Cari pengajuan</label>
                    <input id="inspection-search" type="search" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Nomor tiket, pengusul, atau lokasi">
                </div>
                <div class="inspection-field">
                    <label for="inspection-status">Status</label>
                    <select id="inspection-status" name="status">
                        <option value="">Semua status</option>
                        <option value="diajukan" @selected($filters['status'] === 'diajukan')>Diajukan</option>
                        <option value="diperiksa" @selected($filters['status'] === 'diperiksa')>Diperiksa</option>
                    </select>
                </div>
                <div class="inspection-field">
                    <label for="inspection-assignment">Penugasan</label>
                    <select id="inspection-assignment" name="penugasan">
                        <option value="">Semua penugasan</option>
                        <option value="unassigned" @selected($filters['penugasan'] === 'unassigned')>Belum ditugaskan</option>
                        <option value="assigned" @selected($filters['penugasan'] === 'assigned')>Sudah ditugaskan</option>
                    </select>
                </div>
                <div class="inspection-field">
                    <label for="inspection-staff">Petugas</label>
                    <select id="inspection-staff" name="staff_id">
                        <option value="">Semua petugas</option>
                        @foreach($filterStaff as $person)
                            <option value="{{ $person->id }}" @selected($filters['staff_id'] === (int) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="button inspection-primary" type="submit">Terapkan</button>
                @if(implode('', $filters) !== '')
                    <a class="inspection-reset" href="{{ route('pemerintah.antrean.index') }}">Reset filter</a>
                @endif
            </form>

            @if($pengajuans->isEmpty())
                <div class="inspection-empty">
                    @if(implode('', $filters) !== '')
                        <h3>Tidak ada pengajuan yang cocok</h3>
                        <p>Ubah kata kunci atau filter untuk mencari lagi.</p>
                    @else
                        <h3>Antrean masih kosong</h3>
                        <p>Belum ada pengajuan di halaman ini.</p>
                    @endif
                </div>
            @else
                <ul class="inspection-queue-list">
                    @foreach($pengajuans as $item)
                        @php($ticket = $item->nomor_tiket ?: 'Pengajuan #'.$item->id)
                        @php($chosen = $selected?->id === $item->id)
                        <li>
                            <a class="inspection-queue-row"
                                href="{{ route('pemerintah.antrean.index', $queueQuery + ['pengajuan' => $item->id]) }}#inspection-preview"
                                data-inspection-select="{{ $item->id }}" @if($chosen) aria-current="true" @endif>
                                <span class="inspection-queue-row__main">
                                    <span class="inspection-ticket">{{ $ticket }}</span>
                                    <strong>{{ $item->user?->name ?? 'Pengusul tidak tersedia' }}</strong>
                                    @if(filled($item->lokasi?->alamat_deskriptif))
                                        <span class="inspection-queue-row__address">{{ $item->lokasi->alamat_deskriptif }}</span>
                                    @endif
                                </span>
                                <span class="inspection-queue-row__status">
                                    <span class="inspection-badge" data-status="{{ $item->status_terkini }}">{{ ucfirst($item->status_terkini) }}</span>
                                    <span>{{ $assignments[$item->id]->staff_name ?? 'Belum ditugaskan' }}</span>
                                </span>
                                <span class="inspection-queue-row__arrow" aria-hidden="true">&rsaquo;</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif

            {{ $pengajuans->onEachSide(1)->links('pemerintah.inspection-queue.pagination') }}
        </section>

        @if($selected)
            @include('pemerintah.inspection-queue.preview')
        @endif
    </div>
</div>
@endsection
