@extends('layouts.app')
@section('title', 'Antrean Pemeriksaan | TerangDesa')
@section('body-class', 'admin-page')
@section('breadcrumb', 'Antrean pemeriksaan')
@section('content')
    <header class="page-heading"><p class="eyebrow">OPERASIONAL PEMERINTAH</p><h1>Antrean pemeriksaan</h1><p>Pengajuan yang menunggu pemeriksaan dan petugas penanggung jawabnya.</p></header>
    @can('staff.permission', \App\Services\StaffPermissionCatalog::FOLLOW_UP)
        <p><a class="button" href="{{ route('pemerintah.tindak-lanjut.index') }}">Daftar tindak lanjut</a></p>
    @endcan
    @if(session('status'))<div class="notice notice--success" role="status">{{ session('status') }}</div>@endif
    @if($pengajuans->isEmpty())
        <section class="panel" style="padding:2rem"><h2>Antrean masih kosong</h2><p>Belum ada pengajuan yang perlu ditugaskan.</p></section>
    @else
        <div class="panel" style="overflow-x:auto"><table class="data-table"><thead><tr><th>Nomor pengajuan</th><th>Pengusul</th><th>Status</th><th>Petugas</th><th>Diperbarui</th><th></th></tr></thead><tbody>
        @foreach($pengajuans as $item)<tr>
            <td>{{ $item->nomor_tiket ?: 'Pengajuan #'.$item->id }}</td><td>{{ $item->user?->name ?? 'Tidak tersedia' }}</td>
            <td>{{ ucfirst($item->status_terkini) }}</td><td>{{ $assignments[$item->id]->staff_name ?? 'Belum ditugaskan' }}</td>
            <td>{{ $item->status_diperbarui_pada ? \Illuminate\Support\Carbon::parse($item->status_diperbarui_pada)->locale('id')->translatedFormat('d M Y, H:i') : '—' }}</td>
            <td><a class="button" href="{{ route('pemerintah.antrean.show', $item) }}">Lihat detail</a></td>
        </tr>@endforeach
        </tbody></table></div>
        <div class="pagination-wrap">{{ $pengajuans->links() }}</div>
    @endif
@endsection
