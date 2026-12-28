<div class="inspection-evidence">
    <h3>Bukti pendukung <span>({{ $submission->bukti->count() }})</span></h3>
    @if($submission->bukti->isEmpty())
        <p class="inspection-muted">Tidak ada bukti pendukung.</p>
    @else
        @php($storageConfigured = \App\Services\R2Configuration::missing() === [])
        @unless($storageConfigured)
            <p class="inspection-notice inspection-notice--error inspection-evidence__notice" role="status">
                Penyimpanan foto belum dikonfigurasi. Hubungi admin agar foto bukti bisa dibuka.
            </p>
        @endunless
        <ul @class(['inspection-gallery' => $storageConfigured])>
            @foreach($submission->bukti as $evidence)
                <li>
                    @if($storageConfigured)
                        @php($evidenceUrl = route('pemerintah.verifikasi.evidence', [$submission->id, $evidence->id]))
                        <a href="{{ $evidenceUrl }}" target="_blank" rel="noopener noreferrer">
                            @if(in_array($evidence->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true))
                                <span class="inspection-gallery__media">
                                    <span class="inspection-gallery__fallback" aria-hidden="true">Memuat pratinjau…</span>
                                    <img src="{{ $evidenceUrl }}" alt="" width="320" height="160" loading="lazy" decoding="async" referrerpolicy="no-referrer" data-inspection-photo>
                                </span>
                            @endif
                            <span class="inspection-gallery__filename">{{ $evidence->nama_file_asli }} <span aria-hidden="true">&nearr;</span></span>
                            <span class="inspection-visually-hidden">(buka di tab baru)</span>
                        </a>
                    @else
                        <strong class="inspection-gallery__filename">{{ $evidence->nama_file_asli }}</strong>
                    @endif
                    @if(filled($evidence->keterangan))
                        <p class="inspection-muted">{{ $evidence->keterangan }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
