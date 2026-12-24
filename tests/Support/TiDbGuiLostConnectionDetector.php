<?php

namespace Tests\Support;

use Illuminate\Database\LostConnectionDetector;
use Throwable;

class TiDbGuiLostConnectionDetector extends LostConnectionDetector
{
    public function causedByLostConnection(Throwable $e): bool
    {
        return parent::causedByLostConnection($e)
            || str_contains(strtolower($e->getMessage()), 'connection was forcibly closed by the remote host');
    }
}
