<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCatatanKandidatPrioritasRequest extends FormRequest
{
    public function rules(): array
    {
        return ['catatan_pertimbangan' => ['present', 'nullable', 'string', 'max:2000']];
    }
}
