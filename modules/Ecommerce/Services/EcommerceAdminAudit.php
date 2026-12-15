<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Facades\Log;
use Modules\Ecommerce\Models\EcommerceAdminAction;

/**
 * @group Ecommerce-Service-AdminAudit
 *
 * One line per admin decision about money or stock (cancel, retry, decide, mark paid, withhold, adjust). Recording
 * never blocks the action it describes: a failure to write the trail is logged, not thrown.
 */
class EcommerceAdminAudit
{
    /** @param  array<string, mixed>  $meta */
    public static function record(string $action, string $subjectType, int|string $subjectId, ?string $note = null, array $meta = [], ?int $storeId = null, ?int $adminId = null): void
    {
        try {
            EcommerceAdminAction::query()->create([
                'admin_id' => $adminId ?? (auth()->id() ? (int) auth()->id() : null),
                'action' => $action,
                'subject_type' => $subjectType,
                'subject_id' => (string) $subjectId,
                'ecommerce_store_id' => $storeId,
                'note' => $note ? mb_substr($note, 0, 1000) : null,
                'meta' => $meta ?: null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Ecommerce admin audit failed', ['action' => $action, 'subject' => "$subjectType:$subjectId", 'message' => $e->getMessage()]);
        }
    }

    /** @return array<int, array<string, mixed>> newest first */
    public static function for(string $subjectType, int|string $subjectId): array
    {
        return EcommerceAdminAction::query()->where('subject_type', $subjectType)->where('subject_id', (string) $subjectId)
            ->orderByDesc('id')->limit(50)->get()
            ->map(fn ($a) => ['id' => $a->id, 'admin_id' => $a->admin_id, 'action' => $a->action, 'note' => $a->note, 'meta' => $a->meta, 'at' => $a->created_at?->toIso8601String()])->all();
    }
}
