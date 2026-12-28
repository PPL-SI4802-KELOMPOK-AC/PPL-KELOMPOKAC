<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveKandidatPrioritasRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'arah' => ['required', Rule::in(['naik', 'turun'])],
            'posisi' => ['required', 'integer', 'min:1'],
            'tetangga_id' => ['required', 'integer', 'min:1'],
            'posisi_tetangga' => ['required', 'integer', 'min:1'],
        ];
    }
}
