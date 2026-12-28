<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class SaveWilayahRequest extends LocationRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'pemerintah';
    }

    public function rules(): array
    {
        return [
            'nama_wilayah' => ['required', 'string', 'max:150'],
            'kode_referensi' => ['nullable', 'string', 'max:32', Rule::unique('wilayah', 'kode_referensi')->ignore($this->route('wilayah'))],
            'tingkat_wilayah' => ['required', 'string', 'max:50'],
            'alamat_deskriptif' => ['required', 'string', 'max:10000'],
            ...$this->coordinateRules(),
            'jumlah_kk_terdampak' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'jumlah_warga_terdampak' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'kondisi_listrik' => ['nullable', Rule::in(array_keys(config('wilayah.kondisi_listrik')))],
            'sumber_data' => ['nullable', 'string', 'max:255'],
            'data_per_tanggal' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'kode_referensi.unique' => 'Kode referensi sudah digunakan oleh wilayah lain.',
            'required_with' => 'Lintang dan bujur harus diisi berpasangan.',
            'between' => ':attribute harus berada antara :min dan :max.',
            'integer' => ':attribute harus berupa bilangan bulat.',
            'min' => ':attribute tidak boleh negatif.',
            'max.numeric' => ':attribute maksimal :max.',
            'in' => 'Pilih kondisi listrik yang tersedia.',
            'date_format' => 'Tanggal pengamatan harus berupa tanggal lengkap yang valid.',
        ];
    }

    public function attributes(): array
    {
        return [
            'nama_wilayah' => 'Nama wilayah', 'kode_referensi' => 'Kode referensi',
            'tingkat_wilayah' => 'Tingkat wilayah', 'alamat_deskriptif' => 'Alamat lengkap',
            'latitude' => 'Lintang', 'longitude' => 'Bujur',
            'jumlah_kk_terdampak' => 'Jumlah KK', 'jumlah_warga_terdampak' => 'Jumlah warga',
            'kondisi_listrik' => 'Kondisi listrik', 'sumber_data' => 'Sumber data',
            'data_per_tanggal' => 'Tanggal pengamatan',
        ];
    }
}
