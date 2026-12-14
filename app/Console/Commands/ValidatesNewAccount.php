<?php

namespace App\Console\Commands;

use Illuminate\Support\Facades\Validator;

trait ValidatesNewAccount
{
    private function validAccount(array $data, int $min, int $max): bool
    {
        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', "min:$min", "max:$max", 'confirmed'],
        ]);
        if ($validator->passes()) {
            return true;
        }
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return false;
    }
}
