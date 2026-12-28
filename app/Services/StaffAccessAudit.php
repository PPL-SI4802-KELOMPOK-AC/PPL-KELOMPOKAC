<?php

namespace App\Services;

use App\Models\AdminActivityLog;
use App\Models\StaffAccessProfile;
use App\Models\User;

class StaffAccessAudit
{
    public function record(User $actor, StaffAccessProfile $profile, ProfileChange $change): void
    {
        $log = new AdminActivityLog;
        $log->forceFill(['actor_id' => $actor->id, 'actor_name' => $actor->name, ...$change->subject($profile->name),
            'target_type' => 'profile', 'target_id' => $profile->id,
            'action' => $change->action, 'result' => 'success', 'changes' => $change->differences(), 'created_at' => now()])->save();
    }
}
