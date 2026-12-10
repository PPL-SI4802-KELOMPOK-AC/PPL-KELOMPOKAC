@extends('layouts.admin')
@section('title', 'Tambah Artikel | Admin TerangDesa')
@section('breadcrumb', 'Tambah Artikel')

@section('content')
<section class="admin-intro">
    <div>
        <h1 id="artikel-form-title">Tambah Artikel</h1>
        <p>Isian bertanda <span aria-hidden="true">*</span> wajib dilengkapi.</p>
    </div>
</section>

@if(session('notice'))
    <div class="notice" role="status">{{ session('notice') }}</div>
@endif

<section class="panel admin-form-panel" aria-labelledby="artikel-form-title">
    <form method="POST" action="{{ route('admin.artikel.store') }}" class="admin-user-form">
        @csrf

        @if($errors->any())
            <div class="form-alert" role="alert">Draf belum disimpan. Periksa isian yang ditandai.</div>
        @endif

        <div class="field">
            <label for="judul">Judul <span aria-hidden="true">*</span></label>
            <input id="judul" name="judul" type="text" required maxlength="255"
                value="{{ is_string(old('judul')) ? old('judul') : '' }}"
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
                @error('ringkasan') aria-invalid="true" aria-describedby="ringkasan-error" @enderror>{{ is_string(old('ringkasan')) ? old('ringkasan') : '' }}</textarea>
            @error('ringkasan')
                <span class="field-error" id="ringkasan-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="field">
            <label for="isi">Isi <span aria-hidden="true">*</span></label>
            <textarea id="isi" name="isi" rows="10" required
                @error('isi') aria-invalid="true" aria-describedby="isi-error" @enderror>{{ is_string(old('isi')) ? old('isi') : '' }}</textarea>
            @error('isi')
                <span class="field-error" id="isi-error">{{ $message }}</span>
            @enderror
        </div>

        @php
            $kategoriId = old('kategori_id');
            $kategoriId = is_scalar($kategoriId) ? (string) $kategoriId : '';
        @endphp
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
            <button class="button button--primary" type="submit">Simpan Draf</button>
        </div>
    </form>
</section>
@endsection
