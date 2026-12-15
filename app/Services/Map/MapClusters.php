<?php

namespace App\Services\Map;

final class MapClusters
{
    public function features(array $records, int $zoom, ?array $bbox): array
    {
        $cells = [];
        $scale = 256 * 2 ** $zoom;
        foreach ($records as $record) {
            [$lng, $lat] = $record['location']['coordinates'];
            if ($bbox && ($lng < $bbox[0] || $lat < $bbox[1] || $lng > $bbox[2] || $lat > $bbox[3])) {
                continue;
            }
            $x = ($lng + 180) / 360 * $scale;
            $sin = sin(deg2rad($lat));
            $y = (.5 - log((1 + $sin) / (1 - $sin)) / (4 * M_PI)) * $scale;
            $key = floor($x / 54).':'.floor($y / 54);
            $cells[$key][] = $record;
        }
        $features = [];
        foreach ($cells as $cell) {
            if (count($cell) === 1) {
                $features[] = ['type' => 'village', 'record' => $cell[0]];
                continue;
            }
            $features[] = $this->clusterFeature($cell);
        }

        return $features;
    }

    private function clusterFeature(array $cell): array
    {
        $coordinates = array_column(array_column($cell, 'location'), 'coordinates');
        $lngs = array_column($coordinates, 0);
        $lats = array_column($coordinates, 1);
        $counts = array_count_values(array_column($cell, 'category'));
        $center = [array_sum($lngs) / count($lngs), array_sum($lats) / count($lats)];
        usort($coordinates, fn ($a, $b) => (($a[0] - $center[0]) ** 2 + ($a[1] - $center[1]) ** 2) <=> (($b[0] - $center[0]) ** 2 + ($b[1] - $center[1]) ** 2));
        // Anggota terdekat pusat kelompok tetap berada di desa/provinsi, berbeda dari rata-rata yang bisa di laut.
        return ['type' => 'cluster', 'count' => count($cell), 'coordinates' => $coordinates[0],
            'bounds' => [[min($lats), min($lngs)], [max($lats), max($lngs)]], 'categories' => $counts];
    }
}
