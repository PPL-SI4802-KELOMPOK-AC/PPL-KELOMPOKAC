@php($assignmentRoute = ['pengajuan' => $submission] + ($assignmentQuery ?? []))
<form class="inspection-form" method="POST" action="{{ route('pemerintah.antrean.assign', $assignmentRoute) }}">
    @csrf
    @method('PUT')
    <div class="inspection-field">
        <label for="staff_id">Petugas Pemerintah aktif dan berizin</label>
        <select id="staff_id" name="staff_id" required>
            <option value="">Pilih petugas</option>
            @foreach($staff as $person)
                <option value="{{ $person->id }}" @selected(old('staff_id', $currentAssignment?->staff_id) == $person->id)>{{ $person->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="inspection-field">
        <label for="initial_note">Catatan awal <span>(opsional)</span></label>
        <textarea id="initial_note" name="initial_note" rows="3" maxlength="2000">{{ old('initial_note', $currentAssignment?->initial_note) }}</textarea>
    </div>
    <div class="inspection-actions">
        <button class="button inspection-primary" type="submit">{{ $currentAssignment ? 'Simpan pengalihan' : 'Tugaskan petugas' }}</button>
    </div>
</form>
@if($currentAssignment)
    <form class="inspection-release" method="POST" action="{{ route('pemerintah.antrean.release', $assignmentRoute) }}" onsubmit="return confirm('Lepaskan penugasan petugas ini?')">
        @csrf
        @method('DELETE')
        <button class="button inspection-danger" type="submit">Lepaskan penugasan</button>
    </form>
@endif
