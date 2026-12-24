<?php

namespace App\Services;

use App\Models\AdminAuditLog;

class AuditService
{
    public function log(string $action, ?string $targetType = null, ?int $targetId = null, array $meta = []): void
    {
        try {
            AdminAuditLog::create([
                'user_id' => auth()->id(),
                'action' => $action,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'meta' => $meta ?: null,
                'ip' => request()->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Audit logging must never block the main action.
        }
    }
}
