<section class="inspection-form" aria-labelledby="draft-title" dusk="ringkasan-draf">
    <h3 id="draft-title">Tinjau draf tindak lanjut</h3>
    <div>
        <strong>{{ ucfirst($draft->status_asal) }} → {{ ucfirst($draft->status_tujuan) }}</strong>
        <p class="inspection-muted">Diperbarui @include('pemerintah.tindak-lanjut.time', ['timestamp' => $draft->updated_at])</p>
    </div>
    <div>
        <strong>{{ $draft->status_tujuan === 'ditolak' ? 'Alasan penolakan (dapat dilihat pengusul)' : 'Catatan petugas' }}</strong>
        <p class="inspection-note">{{ $draft->catatan ?? 'Belum diisi' }}</p>
    </div>
    @if($stale)
        <p class="inspection-notice inspection-notice--error">Status atau hasil verifikasi sudah berubah. Hapus draf lama lalu tinjau tindakan yang tersedia.</p>
    @else
        <p class="inspection-muted">Penerapan mengubah status pengajuan, mencatat riwayat dan memicu notifikasi kepada pengusul.</p>
        <form method="POST" action="{{ route('pemerintah.tindak-lanjut.apply', [$pengajuan, $draft]) }}"
              dusk="terapkan-draf" onsubmit="return confirm('Terapkan perubahan status pengajuan ini?')">
            @csrf
            <input type="hidden" name="versi" value="{{ $draft->versi }}">
            <button class="button {{ $draft->status_tujuan === 'ditolak' ? 'inspection-danger' : 'inspection-primary' }}" type="submit">Terapkan perubahan</button>
        </form>
    @endif
    <div class="inspection-actions">
        @unless($stale)
            <a class="button" href="{{ route('pemerintah.tindak-lanjut.show', [$pengajuan, 'ubah' => 1]) }}">Ubah draf</a>
        @endunless
        <form method="POST" action="{{ route('pemerintah.tindak-lanjut.destroy', [$pengajuan, $draft]) }}"
              onsubmit="return confirm('Hapus draf tindak lanjut ini?')">
            @csrf
            @method('DELETE')
            <input type="hidden" name="versi" value="{{ $draft->versi }}">
            <button class="button inspection-danger" type="submit">Hapus draf</button>
        </form>
    </div>
</section>
