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
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function record(?User $user, string $action, ?Model $subject = null, array $oldValues = [], array $newValues = []): AuditLog
    {
        return AuditLog::query()->create([
            'number' => $this->numbers->next(DocumentType::AUDIT),
            'user_id' => $user?->id,
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $oldValues ?: null,
            'new_values' => $newValues ?: null,
        ]);
    }
}
