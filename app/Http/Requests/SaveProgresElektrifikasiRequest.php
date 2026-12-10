<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProgresElektrifikasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'pemerintah';
    }

    public function rules(): array
    {
        return [
            'wilayah_id' => ['required', 'integer', 'exists:wilayah,id'],
            'pengajuan_id' => ['nullable', 'integer', 'exists:pengajuan_plts,id'],
            'tahap' => ['nullable', 'string', Rule::in(['Survei', 'Pemasangan', 'Selesai'])],
            'tanggal_progres' => ['nullable', 'date'],
            'capaian_kk' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'keterangan' => ['nullable', 'string', 'max:5000'],
            'alasan_koreksi' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
