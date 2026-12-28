<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Lookups\DocumentType;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditService
{
    public function __construct(private DocumentNumberService $numbers) {}

    /**
     * With where it came from, unless the server did it by itself (queue, commands).
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function record(?User $user, string $action, ?Model $subject = null, array $oldValues = [], array $newValues = []): AuditLog
    {
        $request = request();
        $isFromBrowser = $request->route() !== null;

        return AuditLog::query()->create([
            'number' => $this->numbers->next(DocumentType::AUDIT),
            'user_id' => $user?->id,
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $oldValues ?: null,
            'new_values' => $newValues ?: null,
            'ip_address' => $isFromBrowser ? $request->ip() : null,
            'user_agent' => $isFromBrowser ? mb_substr((string) $request->userAgent(), 0, 512) : null,
        ]);
    }
}
