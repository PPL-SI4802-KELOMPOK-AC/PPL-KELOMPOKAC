@php
    $target = array_key_first($actions);
    $reject = $target === 'ditolak';
    $url = $draft ? route('pemerintah.tindak-lanjut.update', [$pengajuan, $draft])
        : route('pemerintah.tindak-lanjut.store', $pengajuan);
@endphp
<form class="inspection-form" method="POST" action="{{ $url }}" dusk="form-tindak-lanjut">
    @csrf
    @if($draft)
        @method('PUT')
        <input type="hidden" name="versi" value="{{ $draft->versi }}">
    @endif
    <input type="hidden" name="status_awal" value="{{ $pengajuan->status_terkini }}">
    <div class="inspection-field">
        <label for="tindakan">Status tujuan</label>
        <select name="tindakan" id="tindakan">
            @foreach($actions as $status => $label)
                <option value="{{ $status }}">{{ ucfirst($status) }} · {{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="inspection-field">
        <label for="alasan">{{ $reject ? 'Alasan penolakan (dapat dilihat pengusul)' : 'Catatan petugas (opsional)' }}</label>
        <textarea name="alasan" id="alasan" rows="4" maxlength="2000" aria-describedby="draft-help">{{ old('alasan', $draft?->catatan) }}</textarea>
        <small id="draft-help">{{ $reject ? 'Wajib diisi sebelum draf diterapkan.' : 'Catatan ini hanya untuk petugas.' }}</small>
    </div>
    <p class="inspection-muted">Simpan untuk meninjau draf. Status warga baru berubah setelah draf diterapkan.</p>
    <div class="inspection-actions">
        <button type="submit" class="button inspection-primary">{{ $draft ? 'Simpan perubahan' : 'Simpan draf' }}</button>
        @if($draft)
            <a class="button" href="{{ route('pemerintah.tindak-lanjut.show', $pengajuan) }}">Batal</a>
        @endif
    </div>
</form>
