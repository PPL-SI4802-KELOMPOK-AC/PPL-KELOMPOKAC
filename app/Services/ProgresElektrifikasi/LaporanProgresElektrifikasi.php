<?php

namespace App\Services\ProgresElektrifikasi;

use App\Models\ProgresElektrifikasi;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class LaporanProgresElektrifikasi
{
    /**
     * Return the latest effective finalized record per region at the period end.
     * Final corrections supersede the record they reference; drafts are never read.
     *
     * @return Collection<int, ProgresElektrifikasi>
     */
    public function terbaruPerWilayahSampai(CarbonInterface|string $akhirPeriode): Collection
    {
        $records = ProgresElektrifikasi::query()->with(['wilayah', 'pencatat:id,name'])
            ->where('status', 'final')->whereDate('tanggal_progres', '<=', $akhirPeriode)
            ->orderBy('wilayah_id')->orderByDesc('tanggal_progres')->orderByDesc('id')->get();

        $superseded = $records->whereNotNull('dikoreksi_dari_id')->pluck('dikoreksi_dari_id')->map(fn ($id) => (int) $id)->all();
        return $records->reject(fn (ProgresElektrifikasi $record) => in_array((int) $record->id, $superseded, true))
            ->groupBy('wilayah_id')->map(fn (Collection $regionRecords) => $regionRecords->first())->values();
    }
}
