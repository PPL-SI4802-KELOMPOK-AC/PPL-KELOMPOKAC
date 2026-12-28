<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreKandidatPrioritasRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'wilayah_id' => ['required', 'integer', 'min:1'],
            'catatan_pertimbangan' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
