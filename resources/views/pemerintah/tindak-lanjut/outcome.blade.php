@if($outcome === \App\Services\Pengajuan\FinalVerification::SUPPORTS_CONTINUATION)
    <span class="follow-up-outcome" data-status="layak">
        <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>
        Layak
    </span>
@elseif($outcome === \App\Services\Pengajuan\FinalVerification::SUPPORTS_REJECTION)
    <span class="follow-up-outcome" data-status="tidak_layak">
        <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m9 9 6 6m0-6-6 6"/></svg>
        Tidak layak
    </span>
@else
    <span class="follow-up-outcome">
        <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
        Menunggu
    </span>
@endif
