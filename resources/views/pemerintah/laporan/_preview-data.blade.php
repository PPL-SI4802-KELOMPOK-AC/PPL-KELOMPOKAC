<div class="report-summary" aria-label="Ringkasan laporan">
    <article class="report-metric"><span>Pengajuan periode ini</span><strong data-report-count="pengajuan">{{ number_format($preview['summary']['pengajuan'], 0, ',', '.') }}</strong><small>Status terkini sesuai filter</small></article>
    <article class="report-metric"><span>Wilayah dalam cakupan</span><strong data-report-count="wilayah">{{ number_format($preview['summary']['wilayah'], 0, ',', '.') }}</strong><small>Wilayah unik di master wilayah</small></article>
    <article class="report-metric"><span>Wilayah tahap selesai</span><strong data-report-count="plts-selesai">{{ number_format($preview['summary']['plts_selesai'], 0, ',', '.') }}</strong><small>Catatan final terakhir sampai akhir periode</small></article>
</div>
<section class="report-panel" aria-labelledby="report-preview-title">
    <div class="report-section-heading">
        <div>
            <h2 id="report-preview-title">Pratinjau rekap kabupaten</h2>
            <p>{{ \Carbon\CarbonImmutable::parse($filters['periode_awal'])->locale('id')->translatedFormat('d M Y') }}
                – {{ \Carbon\CarbonImmutable::parse($filters['periode_akhir'])->locale('id')->translatedFormat('d M Y') }}
                · {{ $preview['district_name'] }}</p>
            <p>Status pengajuan: {{ \App\Services\GovernmentDashboard::STATUSES[$filters['status_filter'] ?? ''] ?? 'Semua status' }}
                · Dihitung {{ $preview['generated_at']->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }} WIB</p>
        </div>
    </div>
    <div class="report-table-wrap"><table class="report-table"><thead><tr><th>Kabupaten/kota</th><th>Wilayah</th><th>Pengajuan</th><th>PLTS selesai</th><th>KK sasaran</th><th>KK terlayani</th></tr></thead><tbody>
        @forelse($preview['rows'] as $row)
            <tr><th scope="row">{{ $row['kabupaten'] }}</th><td>{{ number_format($row['wilayah'], 0, ',', '.') }}</td><td>{{ number_format($row['pengajuan'], 0, ',', '.') }}</td><td>{{ number_format($row['plts_selesai'], 0, ',', '.') }}</td><td>Belum tersedia</td><td>{{ number_format($row['kk_terlayani'], 0, ',', '.') }}</td></tr>
        @empty
            <tr><td colspan="6" class="report-empty-cell">Tidak ada data wilayah pada cakupan ini.</td></tr>
        @endforelse
        <tr class="report-total"><th scope="row">Total</th><td data-report-total="wilayah">{{ number_format($preview['total']['wilayah'], 0, ',', '.') }}</td><td data-report-total="pengajuan">{{ number_format($preview['total']['pengajuan'], 0, ',', '.') }}</td><td data-report-total="plts-selesai">{{ number_format($preview['total']['plts_selesai'], 0, ',', '.') }}</td><td>Belum tersedia</td><td data-report-total="kk-terlayani">{{ number_format($preview['total']['kk_terlayani'], 0, ',', '.') }}</td></tr>
    </tbody></table></div>
    <p class="report-footnote">KK sasaran belum tersedia dari sumber data yang disepakati. KK terlayani memakai capaian kumulatif final terbaru per wilayah sampai tanggal akhir periode.</p>
</section>
