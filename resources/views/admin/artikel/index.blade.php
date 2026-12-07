@extends('layouts.admin')
@section('title', 'Daftar Artikel Edukasi | Admin TerangDesa')
@section('breadcrumb', 'Daftar Artikel Edukasi')

@section('content')
<section class="admin-intro">
    <div><h1 id="artikel-list-title">Daftar Artikel Edukasi</h1></div>
    <div class="admin-intro-actions">
        <a class="button button--primary" href="{{ route('admin.artikel.create') }}">
            @include('admin.partials.icon', ['name' => 'add'])
            Tambah Artikel
        </a>
    </div>
</section>

@if(session('notice'))
    <div class="notice" role="status">{{ session('notice') }}</div>
@endif

<section class="panel admin-users-panel" aria-labelledby="artikel-list-title">
    <div class="admin-table-wrap" tabindex="0" role="region" aria-label="Daftar artikel edukasi">
        <table class="admin-user-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col">Judul</th>
                    <th scope="col">Kategori</th>
                    <th scope="col">Status</th>
                    <th scope="col">Aksi</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($artikel as $item)
                    <tr role="row">
                        <th scope="row" role="rowheader">{{ $item->judul }}</th>
                        <td role="cell" data-label="Kategori">{{ $item->kategori?->nama ?? 'Tanpa kategori' }}</td>
                        <td role="cell" data-label="Status">
                            <span @class(['admin-access', 'is-inactive' => $item->status !== 'terbit'])>
                                <span aria-hidden="true"></span>
                                {{ match ($item->status) {
                                    'draft' => 'Draf',
                                    'terbit' => 'Terbit',
                                    default => $item->status,
                                } }}
                            </span>
                        </td>
                        <td role="cell" class="admin-action-cell" data-label="Aksi">
                            <a class="admin-edit-link" href="{{ route('admin.artikel.preview', ['artikel' => $item->id]) }}" aria-label="Pratinjau {{ $item->judul }}">
                                Pratinjau<span class="admin-edit-arrow" aria-hidden="true"> ↗</span>
                            </a>
                            <a class="admin-edit-link" href="{{ route('admin.artikel.edit', ['artikel' => $item->id]) }}" aria-label="Edit {{ $item->judul }}">
                                Edit<span class="admin-edit-arrow" aria-hidden="true"> ↗</span>
                            </a>
                            @if($item->status === 'draft' && $item->waktu_terbit_pertama === null)
                                <form method="POST" action="{{ route('admin.artikel.destroy', ['artikel' => $item->id]) }}"
                                    onsubmit="return window.confirm('Hapus draf artikel ini?')">
                                    @csrf
                                    @method('DELETE')

                                    <button class="button" type="submit" aria-label="Hapus Draf {{ $item->judul }}">Hapus Draf</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr role="row" class="admin-empty-row">
                        <td role="cell" colspan="4" class="admin-empty">Belum ada artikel edukasi.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="admin-pagination">
        <p>Menampilkan {{ $artikel->firstItem() ?? 0 }}–{{ $artikel->lastItem() ?? 0 }} dari {{ $artikel->total() }} artikel</p>
        @if($artikel->hasPages())
            <nav aria-label="Halaman daftar artikel">
                @if($artikel->onFirstPage())
                    <span aria-disabled="true">Sebelumnya</span>
                @else
                    <a href="{{ $artikel->previousPageUrl() }}" rel="prev">Sebelumnya</a>
                @endif
                <span>{{ $artikel->currentPage() }} / {{ $artikel->lastPage() }}</span>
                @if($artikel->hasMorePages())
                    <a href="{{ $artikel->nextPageUrl() }}" rel="next">Berikutnya</a>
                @else
                    <span aria-disabled="true">Berikutnya</span>
                @endif
            </nav>
        @endif
    </div>
</section>
@endsection
