@extends('layouts.admin')
@section('title', 'Edit Artikel | Admin TerangDesa')
@section('breadcrumb', 'Edit Artikel')

@section('content')
@php
    $judul = old('judul', $artikel->judul);
    $ringkasan = old('ringkasan', $artikel->ringkasan);
    $isi = old('isi', $artikel->isi);
    $kategoriId = old('kategori_id', $artikel->kategori_id);
    if ($kategoriId !== null && ! is_scalar($kategoriId)) {
        $kategoriId = $artikel->kategori_id;
    }
    $kategoriId = (string) $kategoriId;
@endphp

<section class="admin-intro">
    <div>
        <h1 id="artikel-form-title">Edit Artikel</h1>
        <p>Isian bertanda <span aria-hidden="true">*</span> wajib dilengkapi.</p>
    </div>
</section>

@if(session('notice'))
    <div class="notice" role="status">{{ session('notice') }}</div>
@endif

<section class="panel admin-form-panel" aria-labelledby="artikel-form-title">
    <form method="POST" action="{{ route('admin.artikel.update', ['artikel' => $artikel->id]) }}" class="admin-user-form">
        @csrf
        @method('PATCH')

        @if($errors->any())
            <div class="form-alert" role="alert">Perubahan belum disimpan. Periksa isian yang ditandai.</div>
        @endif

        <div class="field">
            <label for="judul">Judul <span aria-hidden="true">*</span></label>
            <input id="judul" name="judul" type="text" required maxlength="255"
                value="{{ is_string($judul) ? $judul : '' }}"
                @if($errors->hasAny(['judul', 'slug']))
                    aria-invalid="true"
                    aria-describedby="@error('judul') judul-error @enderror @error('slug') slug-error @enderror"
                @endif>
            @error('judul')
                <span class="field-error" id="judul-error">{{ $message }}</span>
            @enderror
            @error('slug')
                <span class="field-error" id="slug-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="field">
            <label for="ringkasan">Ringkasan</label>
            <textarea id="ringkasan" name="ringkasan" rows="3"
                @error('ringkasan') aria-invalid="true" aria-describedby="ringkasan-error" @enderror>{{ is_string($ringkasan) ? $ringkasan : '' }}</textarea>
            @error('ringkasan')
                <span class="field-error" id="ringkasan-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="field">
            <label for="isi">Isi <span aria-hidden="true">*</span></label>
            <textarea id="isi" name="isi" rows="10" required
                @error('isi') aria-invalid="true" aria-describedby="isi-error" @enderror>{{ is_string($isi) ? $isi : '' }}</textarea>
            @error('isi')
                <span class="field-error" id="isi-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="field">
            <label for="kategori_id">Kategori</label>
            <select id="kategori_id" name="kategori_id"
                @error('kategori_id') aria-invalid="true" aria-describedby="kategori-id-error" @enderror>
                <option value="" @selected($kategoriId === '')>Tanpa kategori</option>
                @foreach($daftarKategori as $kategori)
                    <option value="{{ $kategori->id }}" @selected($kategoriId === (string) $kategori->id)>{{ $kategori->nama }}</option>
                @endforeach
            </select>
            @error('kategori_id')
                <span class="field-error" id="kategori-id-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="admin-save-actions">
            <a class="button" href="{{ route('admin.artikel.index') }}">Kembali ke Daftar</a>
            <button class="button button--primary" type="submit">Simpan Perubahan</button>
        </div>
    </form>

    @if($artikel->status === 'draft')
        <form method="POST" action="{{ route('admin.artikel.publish', ['artikel' => $artikel->id]) }}"
            class="admin-save-actions" onsubmit="return window.confirm('Terbitkan artikel ini?')">
            @csrf
            @method('PATCH')

            <p id="artikel-publish-help">Publikasi memakai versi yang sudah tersimpan. Klik Simpan Perubahan terlebih dahulu jika ingin menerbitkan perubahan di editor.</p>
            <button class="button button--primary" type="submit" aria-describedby="artikel-publish-help">Terbitkan</button>
        </form>
    @endif

    @if($artikel->status === 'terbit')
        <form method="POST" action="{{ route('admin.artikel.unpublish', ['artikel' => $artikel->id]) }}"
            class="admin-save-actions" onsubmit="return window.confirm('Tarik artikel ini dari publikasi?')">
            @csrf
            @method('PATCH')

            <button class="button button--primary" type="submit">Tarik dari Publikasi</button>
        </form>
    @endif
</section>
@endsection
