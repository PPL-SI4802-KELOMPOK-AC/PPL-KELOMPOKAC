@extends('layouts.admin')
@section('title', 'Kelola Kategori Edukasi | Admin TerangDesa')
@section('breadcrumb', 'Kelola Kategori Edukasi')

@section('content')
<section class="admin-intro">
    <div><h1 id="kategori-edukasi-list-title">Kelola Kategori Edukasi</h1></div>
    <div class="admin-intro-actions">
        <a class="button button--primary" href="{{ route('admin.kategori-edukasi.create') }}">
            @include('admin.partials.icon', ['name' => 'add'])
            Tambah Kategori
        </a>
    </div>
</section>

@if(session('notice'))
    <div class="notice" role="status">{{ session('notice') }}</div>
@endif

<section class="panel admin-users-panel" aria-labelledby="kategori-edukasi-list-title">
    <div class="admin-table-wrap" tabindex="0" role="region" aria-label="Daftar kategori edukasi">
        <table class="admin-user-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col">Nama Kategori</th>
                    <th scope="col">Jumlah Artikel</th>
                    <th scope="col">Aksi</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($kategori as $item)
                    <tr role="row">
                        <th scope="row" role="rowheader">{{ $item->nama }}</th>
                        <td role="cell" data-label="Jumlah Artikel">{{ $item->artikel_count }}</td>
                        <td role="cell" class="admin-action-cell" data-label="Aksi">
                            <a class="admin-edit-link"
                                href="{{ route('admin.kategori-edukasi.edit', ['kategori' => $item->id]) }}"
                                aria-label="Edit {{ $item->nama }}">
                                Edit<span class="admin-edit-arrow" aria-hidden="true"> ↗</span>
                            </a>
                            @if((int) $item->artikel_count === 0)
                                <form method="POST" action="{{ route('admin.kategori-edukasi.destroy', ['kategori' => $item->id]) }}"
                                    onsubmit="return window.confirm('Hapus kategori ini?')">
                                    @csrf
                                    @method('DELETE')

                                    <button class="button" type="submit" aria-label="Hapus kategori {{ $item->nama }}">Hapus</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr role="row" class="admin-empty-row">
                        <td role="cell" colspan="3" class="admin-empty">Belum ada kategori edukasi.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="admin-pagination">
        <p>Menampilkan {{ $kategori->firstItem() ?? 0 }}–{{ $kategori->lastItem() ?? 0 }} dari {{ $kategori->total() }} kategori</p>
        @if($kategori->hasPages())
            <nav aria-label="Halaman daftar kategori edukasi">
                @if($kategori->onFirstPage())
                    <span aria-disabled="true">Sebelumnya</span>
                @else
                    <a href="{{ $kategori->previousPageUrl() }}" rel="prev">Sebelumnya</a>
                @endif
                <span>{{ $kategori->currentPage() }} / {{ $kategori->lastPage() }}</span>
                @if($kategori->hasMorePages())
                    <a href="{{ $kategori->nextPageUrl() }}" rel="next">Berikutnya</a>
                @else
                    <span aria-disabled="true">Berikutnya</span>
                @endif
            </nav>
        @endif
    </div>
</section>
@endsection
