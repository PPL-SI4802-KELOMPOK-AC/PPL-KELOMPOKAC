<?php

namespace App\Services\Pengajuan;

use App\Models\PengajuanPlts;
use App\Models\Wilayah;

final class VerificationMapPoint
{
    public function __construct(private SubmissionRegion $regions, private LocationCatalog $catalog) {}

    /** @return array{latitude: float, longitude: float, reference: ?string}|null */
    public function forSubmission(PengajuanPlts $submission): ?array
    {
        $location = $submission->lokasi;
        if ($this->validCoordinates($location?->latitude, $location?->longitude)) {
            return ['latitude' => (float) $location->latitude, 'longitude' => (float) $location->longitude, 'reference' => null];
        }

        $regionId = $submission->wilayah_id;
        if ($regionId === null && filled($location?->alamat_deskriptif)) {
            $regionId = $this->regions->fromAddress($location->alamat_deskriptif);
        }
        if ($regionId === null) {
            return null;
        }

        $region = Wilayah::query()->where('tingkat_wilayah', 'desa_kelurahan')
            ->find($regionId, ['nama_wilayah', 'latitude', 'longitude']);
        if (! $this->validCoordinates($region?->latitude, $region?->longitude)
            || ! $this->catalog->containsPoint((float) $region->latitude, (float) $region->longitude)) {
            return null;
        }

        return [
            'latitude' => (float) $region->latitude,
            'longitude' => (float) $region->longitude,
            'reference' => $region->nama_wilayah ?: 'Desa/kelurahan pengajuan',
        ];
    }

    private function validCoordinates(mixed $latitude, mixed $longitude): bool
    {
        return is_numeric($latitude) && abs((float) $latitude) <= 90
            && is_numeric($longitude) && abs((float) $longitude) <= 180;
    }
}
