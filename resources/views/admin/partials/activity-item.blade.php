<article class="admin-activity-item">
    <span class="admin-activity-marker" aria-hidden="true">@include('admin.partials.icon', ['name' => $activity->action === 'user.created' ? 'add' : 'history'])</span>
    <div class="admin-activity-body">
        <div class="admin-activity-heading"><span class="admin-event-badge" data-action="{{ $activity->action }}">{{ \App\Models\AdminActivityLog::ACTIONS[$activity->action] ?? $activity->action }}</span><time datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->timezone('Asia/Jakarta')->format('d M Y, H.i') }} WIB</time></div>
        <p><strong>{{ $activity->actor_name }}</strong> {{ match ($activity->action) {
            'user.created' => 'menambahkan akun',
            'user.updated' => 'memperbarui akun',
            'user.deleted' => 'menghapus akun',
            default => 'melakukan pengelolaan hak akses untuk',
        } }} <strong>{{ $activity->subject_name }}</strong>.</p>
        @if($detailed ?? false)
        @if(str_starts_with($activity->action, 'access.'))<p class="admin-last-update">Target profil #{{ $activity->target_id }} · Hasil: {{ $activity->result === 'success' ? 'Berhasil' : $activity->result }}</p>@endif
        <details class="admin-change-details"><summary>Lihat perubahan <span aria-hidden="true">+</span></summary>
            <dl>
                @foreach(str_starts_with($activity->action, 'access.') ? \App\Models\AdminActivityLog::ACCESS_FIELDS : \App\Models\AdminActivityLog::FIELDS as $field => $label)
                    @if(isset($activity->changes[$field]))
                    <div><dt>{{ $label }}</dt><dd>@if($activity->action !== 'user.created')<span class="admin-change-before">{{ $activity->displayValue($field, $activity->changes[$field]['before']) }}</span><span aria-label="menjadi"> → </span>@endif<span>{{ $activity->displayValue($field, $activity->changes[$field]['after']) }}</span></dd></div>
                    @endif
                @endforeach
                @if($activity->changes['password_changed'] ?? false)<div><dt>Kata sandi</dt><dd>{{ $activity->action === 'user.created' ? 'Kata sandi akun ditetapkan.' : 'Kata sandi diperbarui.' }}</dd></div>@endif
            </dl>
        </details>
        @endif
    </div>
</article>
