<?php

namespace App\Http\Requests;

use App\Services\Pengajuan\LocationCatalog;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveLokasiPengajuanRequest extends LocationRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'masyarakat';
    }

    public function rules(): array
    {
        return [
            'draft_id' => ['nullable', 'integer', 'min:1'],
            'provinsi' => ['required', Rule::in(['Jawa Barat'])],
            'kabupaten' => ['required', 'string', Rule::in(array_keys(app(LocationCatalog::class)->districts()))],
            'kecamatan' => ['required', 'string', 'max:150'],
            'desa' => ['required', 'string', 'max:20'],
            'alamat' => ['required', 'string', 'max:2000'],
            ...$this->coordinateRules(),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $catalog = app(LocationCatalog::class);
            if (! $catalog->selection($this->input('kabupaten'), $this->input('kecamatan'), $this->input('desa'))) {
                $validator->errors()->add('desa', 'Desa/kelurahan harus sesuai dengan kecamatan dan kabupaten/kota yang dipilih.');
            }
            if ($this->filled('latitude') && $this->filled('longitude')
                && ! $catalog->containsPoint((float) $this->input('latitude'), (float) $this->input('longitude'))) {
                $validator->errors()->add('latitude', 'Pilih titik lokasi di wilayah Jawa Barat.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'required_with' => 'Lintang dan bujur harus diisi berpasangan, atau keduanya dikosongkan.',
            'between' => ':attribute berada di luar rentang koordinat yang valid.',
            'in' => 'Pilih :attribute yang tersedia.',
        ];
    }

    public function attributes(): array
    {
        return ['provinsi' => 'Provinsi', 'kabupaten' => 'Kabupaten/kota', 'kecamatan' => 'Kecamatan',
            'desa' => 'Desa/kelurahan', 'alamat' => 'Alamat/kampung', 'latitude' => 'Lintang', 'longitude' => 'Bujur'];
    }
}
