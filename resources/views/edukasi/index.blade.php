@extends('layouts.app')
@section('title', 'Edukasi PLTS | TerangDesa')
@section('breadcrumb', 'Edukasi PLTS')

@section('content')
    <section class="page-intro" aria-labelledby="edukasi-title">
        <h1 id="edukasi-title">Edukasi PLTS</h1>
    </section>

    <section class="panel" aria-labelledby="edukasi-title">
        <form method="GET" action="{{ route('edukasi.index') }}" class="panel-heading">
            <div class="field">
                <label for="kategori">Kategori</label>
                <select id="kategori" name="kategori">
                    <option value="" @selected($kategoriTerpilih === null)>Semua Kategori</option>
                    @foreach($daftarKategori as $kategori)
                        <option value="{{ $kategori->id }}" @selected((string) $kategoriTerpilih === (string) $kategori->id)>{{ $kategori->nama }}</option>
                    @endforeach
                </select>
            </div>
            <button class="button" type="submit">Terapkan Filter</button>
        </form>

        @forelse($artikel as $item)
            <article class="panel-heading">
                <div style="min-width: 0; overflow-wrap: anywhere;">
                    <h2>{{ $item->judul }}</h2>
                    @if($item->waktu_terbit)
                        <p>Diterbitkan <time datetime="{{ $item->waktu_terbit->toDateString() }}">{{ $item->waktu_terbit->locale('id')->translatedFormat('d M Y') }}</time></p>
                    @endif
                    @if(filled($item->ringkasan))
                        <p>{{ $item->ringkasan }}</p>
                    @endif
                </div>
                <a class="button" href="{{ route('edukasi.show', ['slug' => $item->slug]) }}"
                    aria-label="Baca artikel {{ $item->judul }}">Baca Artikel</a>
            </article>
        @empty
            <div class="panel-heading">
                @if($kategoriTerpilih !== null)
                    <p>Belum ada artikel terbit dalam kategori ini.</p>
                @else
                    <p>Belum ada artikel edukasi yang tersedia.</p>
                @endif
            </div>
        @endforelse

        @if($artikel->lastPage() > 1)
            <nav class="pagination" aria-label="Navigasi halaman artikel edukasi">
                <span>Halaman {{ $artikel->currentPage() }} dari {{ $artikel->lastPage() }}</span>
                <div>
                    @if($artikel->previousPageUrl())
                        <a class="button" href="{{ $artikel->previousPageUrl() }}" rel="prev" aria-label="Halaman sebelumnya">‹</a>
                    @else
                        <button class="button" type="button" disabled aria-label="Halaman sebelumnya">‹</button>
                    @endif
                    @if($artikel->hasMorePages())
                        <a class="button" href="{{ $artikel->nextPageUrl() }}" rel="next" aria-label="Halaman berikutnya">›</a>
                    @else
                        <button class="button" type="button" disabled aria-label="Halaman berikutnya">›</button>
                    @endif
                </div>
            </nav>
        @endif
    </section>
@endsection
