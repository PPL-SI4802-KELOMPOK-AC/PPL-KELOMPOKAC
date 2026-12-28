@extends('layouts.admin')
@section('title', 'Konfirmasi hapus akun | Admin TerangDesa')
@section('content')
<section class="admin-intro"><div><h1>Konfirmasi hapus akun</h1></div></section>
<section class="panel access-review" aria-labelledby="delete-account-title">
    <h2 id="delete-account-title">{{ $managedUser->name }}</h2>
    <p>{{ $managedUser->email }}</p>
    @error('confirmed')
        <p class="form-alert" role="alert">{{ $message }}</p>
    @enderror
    @if($reason)
        @unless($errors->has('confirmed'))
            <p class="form-alert" role="alert">{{ $reason }}</p>
        @endunless
        <div class="access-form-actions">
            <a class="button" href="{{ route('admin.users.index') }}">Kembali</a>
            @if(!$managedUser->is(auth()->user()) && $managedUser->is_active)
                <a class="button button--primary" href="{{ route('admin.users.edit', $managedUser) }}">Atur penonaktifan</a>
            @endif
        </div>
    @else
        <p>Akun akan dihapus permanen. Catatan audit tetap tersedia.</p>
        <form method="POST" action="{{ route('admin.users.destroy', $managedUser) }}">
            @csrf
            @method('DELETE')
            <label class="access-check">
                <input type="checkbox" name="confirmed" value="1" required>
                <span>Saya menyetujui penghapusan akun ini.</span>
            </label>
            <div class="access-form-actions">
                <a class="button" href="{{ route('admin.users.index') }}">Batal</a>
                <button class="button access-danger" type="submit">Hapus akun</button>
            </div>
        </form>
    @endif
</section>
@endsection
