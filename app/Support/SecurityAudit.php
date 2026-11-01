<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class SecurityAudit
{
    public static function record(string $action, ?string $target = null): void
    {
        DB::table('security_audit_logs')->insert([
            'user_id' => auth()->id(),
            'action' => $action,
            'target' => $target,
            'ip_address' => request()->ip(),
            'created_at' => now(),
        ]);
    }
}
