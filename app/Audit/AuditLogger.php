<?php

namespace App\Audit;

use App\Auth\Impersonation;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

final class AuditLogger
{
    public function log(string $action, Model $subject, array $meta = []): AuditLog
    {
        return AuditLog::create([
            // While a superadmin views a panel as the owner, the superadmin is who acted.
            'actor_id' => Impersonation::impersonatorId() ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => (string) $subject->getKey(),
            'meta' => $meta ?: null,
        ]);
    }
}
