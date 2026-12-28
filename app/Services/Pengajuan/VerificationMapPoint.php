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
        $point = $this->coordinates($location);
        if ($point !== null) {
            return $point + ['reference' => null];
        }

        $regionId = $submission->wilayah_id;
        if ($regionId === null && filled($location?->alamat_deskriptif)) {
            $regionId = $this->regions->fromAddress($location->alamat_deskriptif);
        }
        if ($regionId === null) {
            return null;
        }

        return $this->villagePoint($regionId);
    }

    private function validCoordinates(mixed $latitude, mixed $longitude): bool
    {
        return is_numeric($latitude) && abs((float) $latitude) <= 90
            && is_numeric($longitude) && abs((float) $longitude) <= 180;
    }

    private function villagePoint(int|string $regionId): ?array
    {
        $region = Wilayah::query()->where('tingkat_wilayah', 'desa_kelurahan')
            ->find($regionId, ['nama_wilayah', 'latitude', 'longitude']);
        $point = $this->coordinates($region);
        if ($point === null || ! $this->catalog->containsPoint($point['latitude'], $point['longitude'])) {
            return null;
        }

        return $point + [
            'reference' => $region->nama_wilayah ?: 'Desa/kelurahan pengajuan',
        ];
    }

    private function coordinates(?object $source): ?array
    {
        $latitude = $source?->latitude;
        $longitude = $source?->longitude;

        return $this->validCoordinates($latitude, $longitude)
            ? ['latitude' => (float) $latitude, 'longitude' => (float) $longitude]
            : null;
    }
}
