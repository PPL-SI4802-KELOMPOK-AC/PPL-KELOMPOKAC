<section id="inspection-preview" class="inspection-card inspection-preview" data-submission="{{ $selected->id }}" aria-labelledby="inspection-preview-title">
    <div class="inspection-preview__heading">
        <p>Pengajuan terpilih</p>
        <h2 id="inspection-preview-title" class="inspection-ticket" tabindex="-1">{{ $selected->nomor_tiket ?: 'Pengajuan #'.$selected->id }}</h2>
        <span class="inspection-badge" data-status="{{ $selected->status_terkini }}">{{ ucfirst($selected->status_terkini) }}</span>
    </div>
    <div class="inspection-card__body">
        @if(session('status'))
            <div class="inspection-notice" role="status">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="inspection-notice inspection-notice--error" role="alert">{{ $errors->first() }}</div>
        @endif
        @if(! $selectedOnPage)
            <p class="inspection-muted">Pengajuan terpilih berada di luar hasil filter atau halaman ini.</p>
        @endif
        <dl class="inspection-facts inspection-facts--columns">
            <div><dt>Pengusul</dt><dd>{{ $selected->applicant_name ?? 'Tidak tersedia' }}</dd></div>
            <div><dt>Penanggung jawab</dt><dd>{{ $selectedAssignment?->staff_name ?? 'Belum ditugaskan' }}</dd></div>
            <div class="inspection-facts__wide"><dt>Lokasi</dt><dd>{{ $selected->lokasi?->alamat_deskriptif ?: 'Belum tersedia' }}</dd></div>
            @if(is_numeric($selected->lokasi?->latitude) && is_numeric($selected->lokasi?->longitude))
                <div><dt>Koordinat</dt><dd>{{ $selected->lokasi->latitude }}, {{ $selected->lokasi->longitude }}</dd></div>
            @endif
            @if($selected->status_diperbarui_pada)
                <div><dt>Diperbarui</dt><dd>{{ \Illuminate\Support\Carbon::parse($selected->status_diperbarui_pada)->locale('id')->translatedFormat('d M Y, H:i') }}</dd></div>
            @endif
        </dl>

        @if(filled($selected->ringkasan_pengajuan))
            <div class="inspection-preview__summary">
                <h3>Ringkasan pengajuan</h3>
                <p>{{ $selected->ringkasan_pengajuan }}</p>
            </div>
        @endif

        @if($canManageAssignment)
            <section class="inspection-preview__assignment" aria-labelledby="inspection-preview-assignment-title">
                <h3 id="inspection-preview-assignment-title">Kelola penugasan</h3>
                @include('pemerintah.inspection-queue.assignment-form', [
                    'submission' => $selected,
                    'currentAssignment' => $selectedAssignment,
                    'assignmentQuery' => ['return_to_queue' => 1, 'queue_filters' => $queueQuery],
                ])
            </section>
        @endif

        @include('pemerintah.inspection-queue.evidence', ['submission' => $selected, 'evidenceAssignment' => $selectedAssignment])

        <div class="inspection-actions">
            <a class="button" href="{{ route('pemerintah.antrean.show', $selected) }}">Lihat detail</a>
            @if($canOpenVerification)
                <a class="button" href="{{ route('pemerintah.verifikasi.show', $selected->id) }}">Buka verifikasi</a>
            @endif
        </div>
    </div>
</section>
