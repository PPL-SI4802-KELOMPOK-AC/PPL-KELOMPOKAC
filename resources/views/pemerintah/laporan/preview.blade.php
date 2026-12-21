@extends('layouts.app')

@section('title', 'Pratinjau laporan | TerangDesa')
@section('breadcrumb', 'Pratinjau laporan')

@section('content')
@php
    $canSave = app(\App\Services\StaffAccess::class)->allows(auth()->user(), $draft ? 'laporan.update' : 'laporan.create');
@endphp
<div class="report-page">
    <header class="report-heading"><div><p class="eyebrow">RUANG PEMERINTAH</p><h1>Pratinjau laporan</h1><p>Periksa angka dan cakupan sebelum menyimpan draf.</p></div>
        @if($canSave)
            <a class="button" href="{{ $draft ? route('pemerintah.laporan.edit', ['laporan' => $draft->id] + $filters) : route('pemerintah.laporan.create', $filters) }}">Kembali ke formulir</a>
        @else
            <a class="button" href="{{ route('pemerintah.laporan.index') }}">Daftar draf</a>
        @endif
    </header>
    <div class="report-preview-title"><span>Judul draf</span><strong>{{ $filters['judul'] }}</strong></div>
    @include('pemerintah.laporan._preview-data')
    @if($canSave)
    <section class="report-panel report-preview-actions"><p>{{ $draft ? 'Simpan perubahan untuk memperbarui draf yang sedang diedit.' : 'Draf baru akan tersimpan setelah kamu menekan tombol simpan.' }}</p>
        <form method="POST" action="{{ $draft ? route('pemerintah.laporan.update', $draft) : route('pemerintah.laporan.store') }}">
            @csrf @if($draft) @method('PUT') @endif
            @if($draft)<input type="hidden" name="draft_id" value="{{ $draft->id }}">@endif
            @foreach($filters as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <button class="button button--primary" type="submit">{{ $draft ? 'Simpan perubahan' : 'Simpan sebagai draf' }}</button>
        </form>
    </section>
    @endif
</div>
@endsection
