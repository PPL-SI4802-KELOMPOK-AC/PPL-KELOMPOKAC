@php($reference = $mapPoint['reference'] ?? null)
@php($pointLabel = $reference ? 'Desa/kelurahan · '.$reference : 'Titik yang disimpan pemohon')

<section class="inspection-card inspection-map-card" aria-labelledby="inspection-map-title" data-inspection-map-card>
    <div class="inspection-card__heading">
        <h2 id="inspection-map-title">Peta lokasi</h2>
        <button class="button inspection-map-reset" type="button" data-inspection-map-reset hidden>Pusatkan peta</button>
    </div>
    <div class="inspection-map" data-inspection-map
        data-districts-url="{{ asset('data/map-boundaries/districts.geojson') }}"
        @if($mapPoint)
            data-latitude="{{ $mapPoint['latitude'] }}" data-longitude="{{ $mapPoint['longitude'] }}"
            data-point-source="{{ $reference ? 'reference' : 'submission' }}"
            data-point-label="{{ $pointLabel }}"
        @endif
        role="region" aria-label="Peta interaktif pengajuan di Jawa Barat">
        <p class="inspection-map-message" data-inspection-map-message>Peta wilayah belum dimuat.</p>
    </div>
    <div class="inspection-map-caption">
        @if($mapPoint)
            <span @class(['inspection-map-pin', 'inspection-map-pin--reference' => $reference]) aria-hidden="true"></span>
            <span>{{ $pointLabel }}</span>
            <strong>{{ number_format($mapPoint['latitude'], 7, ',', '.') }} / {{ number_format($mapPoint['longitude'], 7, ',', '.') }}</strong>
        @else
            <span>Koordinat pengajuan belum tersedia.</span>
        @endif
    </div>
</section>
