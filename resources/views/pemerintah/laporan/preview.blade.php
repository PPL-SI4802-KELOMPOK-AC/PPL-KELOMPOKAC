@extends('layouts.app')

@section('title', 'Pratinjau laporan | TerangDesa')
@section('breadcrumb', 'Pratinjau laporan')

@section('content')
<div class="report-page">
    <header class="report-heading"><div><p class="eyebrow">RUANG PEMERINTAH</p><h1>Pratinjau laporan</h1><p>Periksa angka dan cakupan sebelum menyimpan draf.</p></div><a class="button" href="{{ $draft ? route('pemerintah.laporan.edit', ['laporan' => $draft->id] + $filters) : route('pemerintah.laporan.create', $filters) }}">Kembali ke formulir</a></header>
    <div class="report-preview-title"><span>Judul draf</span><strong>{{ $filters['judul'] }}</strong></div>
    @include('pemerintah.laporan._preview-data')
    <section class="report-panel report-preview-actions"><p>{{ $draft ? 'Simpan perubahan untuk memperbarui draf yang sedang diedit.' : 'Draf baru akan tersimpan setelah kamu menekan tombol simpan.' }}</p>
        <form method="POST" action="{{ $draft ? route('pemerintah.laporan.update', $draft) : route('pemerintah.laporan.store') }}">
            @csrf @if($draft) @method('PUT') @endif
            @if($draft)<input type="hidden" name="draft_id" value="{{ $draft->id }}">@endif
            @foreach($filters as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <button class="button button--primary" type="submit">{{ $draft ? 'Simpan perubahan' : 'Simpan sebagai draf' }}</button>
        </form>
    </section>
</div>
@endsection
