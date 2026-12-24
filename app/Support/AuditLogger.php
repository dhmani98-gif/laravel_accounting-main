<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class AuditLogger
{
    public function record(
        string $action,
        ?Model $model = null,
        ?array $before = null,
        ?array $after = null,
        array $metadata = [],
        ?Request $request = null,
    ): AuditLog {
        $companyId = app(CompanyContext::class)->id() ?? $model?->getAttribute('company_id');

        if (!$companyId) {
            throw new \LogicException('An active company context is required to write an audit log.');
        }

        return AuditLog::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'user_id' => $request?->user()?->id ?? auth()->id(),
            'action' => $action,
            'auditable_type' => $model ? $model::class : null,
            'auditable_id' => $model?->getKey(),
            'before_snapshot' => $before,
            'after_snapshot' => $after,
            'metadata' => $metadata,
            'ip_hash' => $request?->ip() ? hash('sha256', $request->ip()) : null,
            'occurred_at' => now(),
        ]);
    }
}
