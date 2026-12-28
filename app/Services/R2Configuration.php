<?php

namespace App\Services;

final class R2Configuration
{
    public static function missing(): array
    {
        $config = config('filesystems.disks.r2', []);
        $missing = [];

        foreach (['key' => 'R2_ACCESS_KEY_ID', 'secret' => 'R2_SECRET_ACCESS_KEY',
            'bucket' => 'R2_BUCKET', 'endpoint' => 'R2_ENDPOINT'] as $field => $variable) {
            $value = $config[$field] ?? '';
            if (! is_string($value) || trim($value) === '' || preg_match('/YOUR_|ISI_|CHANGE_ME/i', $value)) {
                $missing[] = $variable;
            }
        }

        return $missing;
    }
}
