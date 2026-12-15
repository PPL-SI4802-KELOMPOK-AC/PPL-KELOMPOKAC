<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class LocationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $coordinates = [];
        foreach (['latitude', 'longitude'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $coordinates[$field] = str_replace(',', '.', trim($value));
            }
        }
        $this->merge($coordinates);
    }

    protected function coordinateRules(): array
    {
        return [
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90', 'decimal:0,7'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180', 'decimal:0,7'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string' => ':attribute harus berupa teks.',
            'max.string' => ':attribute maksimal :max karakter.',
            'numeric' => ':attribute harus berupa angka desimal.',
            'decimal' => ':attribute maksimal 7 angka di belakang koma.',
        ];
    }
}
