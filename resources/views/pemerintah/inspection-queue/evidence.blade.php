@if($canOpenVerification)
    @include('pemerintah.verification.evidence-gallery')
@else
    <div class="inspection-evidence">
        <h3>Bukti pendukung</h3>
        @if(! $submission->bukti_count)
            <p class="inspection-muted">Tidak ada bukti pendukung.</p>
        @else
            <p class="inspection-muted">{{ $submission->bukti_count }} berkas tercatat.</p>
            @if(! $evidenceAssignment)
                <p class="inspection-muted">Foto bisa dibuka setelah pengajuan ditugaskan ke petugas yang punya izin verifikasi.</p>
            @else
                <p class="inspection-muted">Foto hanya bisa dibuka oleh petugas yang ditugaskan dan punya izin verifikasi.</p>
            @endif
        @endif
    </div>
@endif
