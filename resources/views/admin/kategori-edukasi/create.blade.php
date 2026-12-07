@extends('layouts.admin')
@section('title', 'Tambah Kategori Edukasi | Admin TerangDesa')
@section('breadcrumb', 'Tambah Kategori Edukasi')

@section('content')
<section class="admin-intro">
    <div><h1 id="kategori-edukasi-form-title">Tambah Kategori Edukasi</h1></div>
</section>

<section class="panel admin-form-panel" aria-labelledby="kategori-edukasi-form-title">
    <form method="POST" action="{{ route('admin.kategori-edukasi.store') }}" class="admin-user-form">
        @csrf

        <div class="field">
            <label for="nama">Nama Kategori</label>
            <input id="nama" name="nama" type="text" required maxlength="255"
                value="{{ is_string(old('nama')) ? old('nama') : '' }}"
                @error('nama') aria-invalid="true" aria-describedby="nama-error" @enderror>
            @error('nama')
                <span class="field-error" id="nama-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="admin-save-actions">
            <a class="button" href="{{ route('admin.kategori-edukasi.index') }}">Kembali ke Daftar</a>
            <button class="button button--primary" type="submit">Simpan Kategori</button>
        </div>
    </form>
</section>
@endsection
