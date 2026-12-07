@extends('layouts.admin')
@section('title', 'Edit Kategori Edukasi | Admin TerangDesa')
@section('breadcrumb', 'Edit Kategori Edukasi')

@section('content')
<section class="admin-intro">
    <div><h1 id="kategori-edukasi-form-title">Edit Kategori Edukasi</h1></div>
</section>

<section class="panel admin-form-panel" aria-labelledby="kategori-edukasi-form-title">
    <form method="POST" action="{{ route('admin.kategori-edukasi.update', ['kategori' => $kategori->id]) }}" class="admin-user-form">
        @csrf
        @method('PATCH')

        @php($nama = old('nama', $kategori->nama))
        <div class="field">
            <label for="nama">Nama Kategori</label>
            <input id="nama" name="nama" type="text" required maxlength="255"
                value="{{ is_string($nama) ? $nama : '' }}"
                @error('nama') aria-invalid="true" aria-describedby="nama-error" @enderror>
            @error('nama')
                <span class="field-error" id="nama-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="admin-save-actions">
            <a class="button" href="{{ route('admin.kategori-edukasi.index') }}">Kembali ke Daftar</a>
            <button class="button button--primary" type="submit">Simpan Perubahan</button>
        </div>
    </form>
</section>
@endsection
